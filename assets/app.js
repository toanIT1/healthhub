// Điều khiển menu điều hướng trên màn hình nhỏ (mobile/tablet)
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
