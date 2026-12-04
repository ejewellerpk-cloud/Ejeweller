import fs from "fs";
import path from "path";

function walk(dir, out = []) {
    for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
        const p = path.join(dir, e.name);
        if (e.isDirectory()) walk(p, out);
        else if (/\.(js|vue)$/.test(e.name)) out.push(p);
    }
    return out;
}

const routerFiles = walk("resources/js/router");
const named = new Set();
const selfRedirect = [];

for (const f of routerFiles) {
    const t = fs.readFileSync(f, "utf8");
    for (const m of t.matchAll(/name:\s*['"]([^'"]+)['"]/g)) named.add(m[1]);
    // parent name + nearby redirect to same name
    const blocks = t.split(/\{\s*\n/);
    for (const block of blocks) {
        const nameM = block.match(/^\s*path:[^\n]+\n\s*component:[^\n]+\n\s*name:\s*['"]([^'"]+)['"]/);
        const redM = block.match(/redirect:\s*\{\s*name:\s*['"]([^'"]+)['"]/);
        if (nameM && redM && nameM[1] === redM[1]) {
            selfRedirect.push({ file: f, name: nameM[1] });
        }
    }
}

const files = walk("resources/js/components").concat(["resources/js/bootstrap/createShopApp.js"].filter((p) => fs.existsSync(p)));
const missing = new Map();
const patterns = [
    /\$router\.push\(\s*\{\s*name:\s*['"]([^'"]+)['"]/g,
    /router\.push\(\s*\{\s*name:\s*['"]([^'"]+)['"]/g,
    /:to="\{\s*name:\s*'([^']+)'/g,
    /:to='\{\s*name:\s*"([^"]+)"/g,
    /name:\s*'((?:frontend|admin|auth)\.[^']+)'/g,
];

for (const f of files) {
    if (!fs.existsSync(f)) continue;
    const t = fs.readFileSync(f, "utf8");
    for (const re of patterns.slice(0, 4)) {
        for (const m of t.matchAll(re)) {
            const n = m[1];
            if (!named.has(n)) {
                if (!missing.has(n)) missing.set(n, []);
                missing.get(n).push(f);
            }
        }
    }
}

console.log(
    JSON.stringify(
        {
            routeNames: named.size,
            selfRedirectRemaining: selfRedirect,
            missingNamedNavigations: [...missing.entries()].map(([n, fsList]) => ({
                name: n,
                files: [...new Set(fsList)].slice(0, 8),
            })),
        },
        null,
        2
    )
);
