import { readFileSync, writeFileSync, statSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const publicDir = join(root, 'public_html');
const origin = 'https://noeel.ir';

const directory = JSON.parse(readFileSync(join(publicDir, 'merchants', 'directory.json'), 'utf8'));
const merchants = Array.isArray(directory.merchants) ? directory.merchants : [];

const pages = [
  ['/', 'index.php'],
  ['/merchants/', 'merchants/index.php'],
  ['/cooperation/', 'cooperation/index.php'],
  ['/about-us/', 'about-us/index.php'],
  ['/faq/', 'faq/index.php'],
  ['/magazine/', 'magazine/index.php'],
  ['/plans/?plan=hami', 'plans/index.php'],
  ['/plans/?plan=chekyar', 'plans/index.php'],
];

const escape = (value) => value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const lastmod = (relative) => {
  try {
    return statSync(join(publicDir, relative)).mtime.toISOString().slice(0, 10);
  } catch {
    return new Date().toISOString().slice(0, 10);
  }
};

const entries = pages.map(([loc, file]) => ({ loc: origin + loc, lastmod: lastmod(file) }));
const merchantLastmod = lastmod('merchants/directory.json');
for (const merchant of merchants) {
  const id = Number(merchant?.id);
  if (!Number.isInteger(id) || id <= 0) continue;
  entries.push({ loc: `${origin}/merchants/profile.php?id=${id}`, lastmod: merchantLastmod });
}

const body = entries
  .map((entry) => `\t<url>\n\t\t<loc>${escape(entry.loc)}</loc>\n\t\t<lastmod>${entry.lastmod}</lastmod>\n\t</url>`)
  .join('\n');

const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${body}\n</urlset>\n`;
writeFileSync(join(publicDir, 'sitemap.xml'), xml);
console.log(`sitemap.xml: ${entries.length} URLs (${merchants.length} merchants)`);
