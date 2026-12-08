module.exports = async (page) => {
  await page.evaluate(async () => {
    if (document.fonts && document.fonts.ready) {
      await document.fonts.ready;
    }
    // Congelar animaciones/transiciones para capturas deterministas
    const style = document.createElement('style');
    style.innerHTML = '*, *::before, *::after { animation-duration: 0s !important; transition-duration: 0s !important; }';
    document.head.appendChild(style);

    // Congelar saludo horario para tests deterministas a cualquier hora del día
    document.querySelectorAll('#sigem-hero-hi, #sigem-hero-hi span, .sigem-greeting, [class*="saludo"], [class*="greeting"]').forEach((el) => {
      if (el.children.length === 0 && /Buenos días|Buenas tardes|Buenas noches/.test(el.textContent || '')) {
        el.textContent = el.textContent.replace(/Buenos días|Buenas tardes|Buenas noches/, 'Buenos días');
      }
    });
  });
  await new Promise((r) => setTimeout(r, 300));
};
