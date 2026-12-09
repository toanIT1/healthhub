<?php
declare(strict_types=1);

/**
 * Tra cứu triệu chứng 5 lớp (không cần bảng trung gian SymptomArticles / SymptomFacilities):
 * 1) Khớp trực tiếp theo tên/mô tả/chuyên khoa (SQL LIKE)
 * 2) Khớp không dấu tiếng Việt & gợi ý gần đúng (similar_text)
 * 3) Bài viết dự phòng khi chưa có dữ liệu triệu chứng
 * 4) Ghi nhật ký tìm kiếm vào SearchLogs để Admin bổ sung dữ liệu thiếu
 * 5) Tự động gợi ý cơ sở y tế theo Specialty và bài viết liên quan theo từ khóa
 */
function search_symptoms(string $symptomQuery, string $city, array $allSymptoms): array
{
    $result = [
        'matched' => [],
        'relatedArticles' => [],
        'facilities' => [],
        'didYouMean' => [],
        'fallbackArticles' => [],
    ];

    if ($symptomQuery === '') {
        return $result;
    }

    // Lớp 1: Khớp trực tiếp trong SQL Server
    $like = '%' . $symptomQuery . '%';
    $matched = db_fetch_all(
        'SELECT SymptomID, Name, Description, Specialty, WarningText
         FROM Symptoms
         WHERE Name LIKE ? OR Description LIKE ? OR Specialty LIKE ?
         ORDER BY Name',
        [$like, $like, $like]
    );

    // Lớp 2 & 3: Nếu chưa khớp, thử bỏ dấu tiếng Việt hoặc gợi ý gần đúng
    if (!$matched) {
        $normalized = remove_diacritics($symptomQuery);
        $strongMatches = [];
        foreach ($allSymptoms as $candidate) {
            $name = remove_diacritics($candidate['Name']);
            $percent = 0.0;
            similar_text($normalized, $name, $percent);
            if (mb_strlen($normalized) >= 4 && str_contains($name, $normalized)) {
                $strongMatches[] = $candidate;
            } elseif (str_contains($normalized, $name) || $percent >= 55) {
                $result['didYouMean'][] = $candidate;
            }
        }

        if ($strongMatches) {
            $matched = $strongMatches;
        } else {
            $result['didYouMean'] = array_slice($result['didYouMean'], 0, 3);
            $result['fallbackArticles'] = db_fetch_all(
                'SELECT TOP 3 a.Title, a.Slug, a.Summary, c.Name AS CategoryName
                 FROM Articles a
                 JOIN Categories c ON c.CategoryID = a.CategoryID
                 WHERE a.Status = ? AND a.PublishedAt <= SYSUTCDATETIME()
                   AND (a.Title LIKE ? OR a.Summary LIKE ? OR a.Body LIKE ?)',
                ['published', $like, $like, $like]
            );
        }
    }

    // Lớp 4: Lưu log tìm kiếm (bỏ qua nếu bảng SearchLogs chưa tồn tại)
    try {
        db_exec('INSERT INTO SearchLogs (Keyword, FoundCount) VALUES (?, ?)', [
            mb_substr($symptomQuery, 0, 200),
            count($matched),
        ]);
    } catch (RuntimeException) {
        // Không làm gián đoạn trải nghiệm người dùng
    }

    $result['matched'] = $matched;

    // Lớp 5: Tự động tìm cơ sở y tế theo chuyên khoa & bài viết liên quan theo từ khóa
    if ($matched) {
        $specialties = array_values(array_unique(array_filter(array_map(
            static fn(array $row): string => trim((string)$row['Specialty']),
            $matched
        ))));

        if ($specialties) {
            $specConds = implode(' OR ', array_fill(0, count($specialties), 'Specialties LIKE ?'));
            $facilitySql = 'SELECT FacilityID, Name, FacilityType, Address, City, Phone, WebsiteUrl, Specialties, IsVerified
                            FROM Facilities
                            WHERE IsActive = 1 AND (' . $specConds . ')';
            $facilityParams = array_map(static fn(string $s): string => '%' . $s . '%', $specialties);

            if ($city !== '') {
                $facilitySql .= ' AND City LIKE ?';
                $facilityParams[] = '%' . $city . '%';
            }
            $facilitySql .= ' ORDER BY IsVerified DESC, City, Name';
            $result['facilities'] = db_fetch_all($facilitySql, $facilityParams);
        }

        // Gợi ý bài viết liên quan từ tên triệu chứng và chuyên khoa (tối đa 4 bài)
        $keywords = $specialties;
        foreach ($matched as $row) {
            foreach (preg_split('/[,;]+/u', (string)$row['Name']) ?: [] as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $keywords[] = $part;
                }
            }
        }
        $keywords = array_values(array_unique($keywords));

        if ($keywords) {
            $artConds = [];
            $artParams = ['published'];
            foreach ($keywords as $kw) {
                $artConds[] = '(a.Title LIKE ? OR a.Summary LIKE ? OR a.Body LIKE ? OR c.Name LIKE ?)';
                $kwLike = '%' . $kw . '%';
                array_push($artParams, $kwLike, $kwLike, $kwLike, $kwLike);
            }
            $result['relatedArticles'] = db_fetch_all(
                'SELECT TOP 4 a.Title, a.Slug, a.Summary, c.Name AS CategoryName
                 FROM Articles a
                 JOIN Categories c ON c.CategoryID = a.CategoryID
                 WHERE a.Status = ? AND a.PublishedAt <= SYSUTCDATETIME()
                   AND (' . implode(' OR ', $artConds) . ')
                 ORDER BY a.PublishedAt DESC',
                $artParams
            );
        }
    }

    return $result;
}
