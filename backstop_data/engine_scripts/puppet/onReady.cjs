module.exports = async (page) => {
  await page.evaluate(async () => {
    if (document.fonts && document.fonts.ready) {
      await document.fonts.ready;
    }
    // Congelar animaciones/transiciones para capturas deterministas
    const style = document.createElement('style');
    style.innerHTML = '*, *::before, *::after { animation-duration: 0s !important; transition-duration: 0s !important; }';
    document.head.appendChild(style);
  });
  await new Promise((r) => setTimeout(r, 300));
};
