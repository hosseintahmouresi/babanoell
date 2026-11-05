import { spawnSync } from 'node:child_process';
import { mkdtemp, readFile, rename, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const destination = new URL('../public_html/merchants/profiles.json', import.meta.url);
const directory = JSON.parse(await readFile(new URL('../public_html/merchants/directory.json', import.meta.url), 'utf8'));
if (!Array.isArray(directory.merchants) || directory.merchants.length < 1 || directory.merchants.length > 2000) {
    throw new Error('The published merchant index is missing or invalid.');
}
const parent = resolve(tmpdir());
const staging = await mkdtemp(join(parent, 'babanoell-published-profiles-'));
const records = [...directory.merchants];
let next = 0;
let reported = 0;
const failures = [];
try {
    await Promise.all(Array.from({ length: 4 }, async () => {
        for (;;) {
            const record = records[next++];
            if (!record) return;
            try {
                const url = new URL(record.link);
                if (!Number.isSafeInteger(record.id) || record.id < 1 || url.origin !== 'https://babanoell.com'
                    || url.username || url.password || url.search || url.hash || !/^\/seller\/[^/]+\/?$/.test(url.pathname)) {
                    throw new Error('Invalid public merchant address.');
                }
                const response = await fetch(url, { redirect: 'error', signal: AbortSignal.timeout(22000) });
                if (!response.ok) throw new Error(`HTTP ${response.status}`);
                const html = await response.text();
                if (html.length < 1000 || html.length > 1800000) throw new Error('Invalid public profile size.');
                await writeFile(join(staging, `${record.id}.html`), html, { flag: 'wx' });
                if (++reported % 50 === 0) console.log(`Read ${reported} published profiles.`);
            } catch (error) {
                failures.push([record.id, error.message]);
            }
        }
    }));
    if (failures.length) throw new Error(`Unable to read ${failures.length} published profiles: ${JSON.stringify(failures.slice(0, 8))}`);
    const helper = fileURLToPath(new URL('read-published-seller-profiles.php', import.meta.url));
    const result = spawnSync('php', [helper, staging], { encoding: 'utf8', timeout: 80000, maxBuffer: 6000000 });
    if (result.status !== 0) throw new Error('Unable to extract published merchant data.', { cause: result.error || result.stderr || result.stdout });
    const profiles = JSON.parse(result.stdout);
    if (Object.keys(profiles).length !== records.length) throw new Error('Profile output count does not match the directory.');
    const temporary = join(staging, 'profiles.json');
    await writeFile(temporary, result.stdout, { flag: 'wx' });
    const temporaryOutput = new URL(`./.profile-${process.pid}.tmp`, destination);
    try {
        await writeFile(temporaryOutput, await readFile(temporary), { flag: 'wx' });
        await rename(temporaryOutput, destination);
    } finally {
        await rm(temporaryOutput,{ force:true });
    }
    console.log(`Imported visible details for ${records.length} published merchants.`);
} finally {
    if (dirname(resolve(staging)).toLowerCase() === parent.toLowerCase()) await rm(staging,{ recursive:true, force:true });
}
