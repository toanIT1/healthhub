// 1. Điều khiển menu điều hướng trên màn hình nhỏ (mobile/tablet)
const topbar = document.querySelector('.topbar');
const menuButton = document.querySelector('.menu-toggle');
const navLinks = document.querySelectorAll('.nav-links a');

if (menuButton && topbar) {
  const closeMenu = () => {
    topbar.classList.remove('menu-open');
    menuButton.setAttribute('aria-expanded', 'false');
  };

  menuButton.addEventListener('click', () => {
    const isOpen = topbar.classList.toggle('menu-open');
    menuButton.setAttribute('aria-expanded', String(isOpen));
  });

  navLinks.forEach((link) => link.addEventListener('click', closeMenu));

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && topbar.classList.contains('menu-open')) {
      closeMenu();
    }
  });
}

// 2. Đóng dropdown tài khoản khi bấm ra ngoài
const userMenu = document.querySelector('.user-menu');
if (userMenu) {
  document.addEventListener('click', (event) => {
    if (userMenu.open && !userMenu.contains(event.target)) {
      userMenu.open = false;
    }
  });
}

// 3. Mở / đóng hộp thoại đặt lịch (<dialog id="book-modal">)
const bookModal = document.getElementById('book-modal');
if (bookModal && typeof bookModal.showModal === 'function') {
  const slotInput = document.getElementById('modal-slot-id');
  const summaryBox = document.getElementById('book-modal-summary');

  document.querySelectorAll('.js-open-book').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (slotInput) slotInput.value = btn.dataset.slotId || '';
      if (summaryBox) {
        summaryBox.textContent = '';
        const strong = document.createElement('strong');
        strong.textContent = `${btn.dataset.doctor || ''} · ${btn.dataset.facility || ''}`;
        const timeEl = document.createElement('span');
        timeEl.textContent = btn.dataset.time || '';
        summaryBox.append(strong, timeEl);
      }
      bookModal.showModal();
    });
  });

  bookModal.querySelectorAll('.js-close-book').forEach((btn) => {
    btn.addEventListener('click', () => bookModal.close());
  });

  bookModal.addEventListener('click', (event) => {
    if (event.target === bookModal) {
      bookModal.close();
    }
  });
}
