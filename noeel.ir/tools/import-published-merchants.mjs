import { rename, rm, writeFile } from 'node:fs/promises';
import { randomUUID } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const source = new URL('https://babanoell.com/');
const output = new URL('../public_html/merchants/directory.json', import.meta.url);

async function publishedEntries(collection, fields, params = {}) {
    const entries = new Map();
    let total;
    let pages;
    for (let page = 1; pages === undefined || page <= pages; page++) {
        const url = new URL(`wp-json/wp/v2/${collection}`, source);
        url.search = new URLSearchParams({ ...params, per_page: '100', page: String(page), _fields: fields });
        const response = await fetch(url, { redirect: 'error', signal: AbortSignal.timeout(25000) });
        if (!response.ok) throw new Error(`${collection} page ${page}: HTTP ${response.status}`);
        const reportedTotal = Number(response.headers.get('x-wp-total'));
        const reportedPages = Number(response.headers.get('x-wp-totalpages'));
        if (!Number.isSafeInteger(reportedTotal) || !Number.isSafeInteger(reportedPages)
            || reportedTotal < 1 || reportedPages !== Math.ceil(reportedTotal / 100) || reportedPages > 100
            || (pages !== undefined && (pages !== reportedPages || total !== reportedTotal))) {
            throw new Error(`Incomplete or changing WordPress collection: ${collection}`);
        }
        total = reportedTotal;
        pages = reportedPages;
        const records = await response.json();
        if (!Array.isArray(records)) throw new Error(`Invalid ${collection} response`);
        for (const record of records) {
            if (!Number.isSafeInteger(record?.id) || record.id < 1 || entries.has(record.id)) {
                throw new Error(`Invalid or duplicate ${collection} record ID`);
            }
            entries.set(record.id, record);
        }
    }
    if (entries.size !== total) throw new Error(`Incomplete ${collection} results`);
    return [...entries.values()];
}

function terms(records) {
    return records.map(({ id, name }) => {
        if (typeof name !== 'string' || name.trim() === '') throw new Error(`Missing name for term ${id}`);
        return { id, name };
    });
}

function selectedTerms(record, key, known) {
    const values = record[key];
    if (!Array.isArray(values) || values.some(value => !known.has(value))) throw new Error(`Unresolved ${key} for seller ${record.id}`);
    return [...new Set(values)];
}

async function publicCardOrder() {
    const response = await fetch(new URL('merchants/', source), { redirect: 'error', signal: AbortSignal.timeout(25000) });
    if (!response.ok) throw new Error(`Public merchant grid: HTTP ${response.status}`);
    const helper = fileURLToPath(new URL('read-published-merchant-cards.php', import.meta.url));
    const result = spawnSync('php', [helper], { input: await response.text(), encoding: 'utf8', timeout: 12000 });
    if (result.status !== 0) throw new Error('Unable to read the public merchant grid.', { cause: result.error || result.stderr });
    return JSON.parse(result.stdout);
}

const [sellerEntries, provinceEntries, categoryEntries, grid] = await Promise.all([
    publishedEntries('seller', 'id,title,status,link,seller-sub,seller-cat', { status: 'publish', orderby: 'id', order: 'asc' }),
    publishedEntries('seller-cat', 'id,name', { orderby: 'name', order: 'asc' }),
    publishedEntries('seller-sub', 'id,name', { orderby: 'name', order: 'asc' }),
    publicCardOrder(),
]);
const cardPositions = new Map(grid.map((card, index) => [card.id, { ...card, index }]));
const provinces = terms(provinceEntries);
const categories = terms(categoryEntries);
const provinceIds = new Set(provinces.map(term => term.id));
const categoryIds = new Set(categories.map(term => term.id));
const merchants = sellerEntries.map(entry => {
    const { id, title, status, link } = entry;
    const url = new URL(link);
    if (status !== 'publish' || typeof title?.rendered !== 'string' || title.rendered.trim() === ''
        || url.origin !== source.origin || url.username || url.password || url.search || url.hash
        || !/^\/seller\/[^/]+\/?$/.test(url.pathname)) {
        throw new Error(`Unexpected public fields for seller ${id}`);
    }
    const card = cardPositions.get(id);
    return { id, name: title.rendered, link: url.href, cover: card?.cover ?? null, logo: card?.logo ?? null,
        provinces: selectedTerms(entry, 'seller-cat', provinceIds), categories: selectedTerms(entry, 'seller-sub', categoryIds) };
});
merchants.sort((a, b) => (cardPositions.get(a.id)?.index ?? Infinity) - (cardPositions.get(b.id)?.index ?? Infinity) || b.id - a.id);
const usedProvinces = new Set(merchants.flatMap(merchant => merchant.provinces));
const usedCategories = new Set(merchants.flatMap(merchant => merchant.categories));
const snapshot = { source: new URL('merchants/', source).href, merchants,
    provinces: provinces.filter(term => usedProvinces.has(term.id)), categories: categories.filter(term => usedCategories.has(term.id)) };
const temporary = new URL(`./.directory-${randomUUID()}.tmp`, output);
try {
    await writeFile(temporary, JSON.stringify(snapshot, null, 2) + '\n', { flag: 'wx' });
    await rename(temporary, output);
} finally {
    await rm(temporary, { force: true });
}
console.log(`Imported ${merchants.length} published merchants, ${snapshot.provinces.length} provinces and ${snapshot.categories.length} categories.`);
