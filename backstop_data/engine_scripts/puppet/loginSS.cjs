let cachedCookies = null;
let loginPromise = null;

async function performLogin(page) {
  await page.goto('http://127.0.0.1:8010/servicio-social/login', { waitUntil: 'networkidle2', timeout: 30000 });
  await page.waitForSelector('input[type="email"]', { timeout: 15000 });
  await page.type('input[type="email"]', 'servicio@tecnm.edu.mx');
  await page.type('input[type="password"]', 'servicio123');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 30000 }).catch(() => {}),
    page.click('button[type="submit"]'),
  ]);
  await new Promise((r) => setTimeout(r, 800));
  return await page.cookies();
}

module.exports = async (page) => {
  if (!cachedCookies) {
    if (!loginPromise) {
      loginPromise = performLogin(page).then((cookies) => {
        cachedCookies = cookies;
        return cookies;
      });
    }
    cachedCookies = await loginPromise;
  }

  if (cachedCookies && cachedCookies.length > 0) {
    await page.setCookie(...cachedCookies);
  }
};
