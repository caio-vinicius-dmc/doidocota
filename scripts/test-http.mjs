import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';

// Execute only against a disposable, freshly imported local database.
const base = new URL(process.argv[2] ?? 'http://localhost/awdoido-doidocota/');
assert(['localhost', '127.0.0.1', '[::1]'].includes(base.hostname) && base.pathname.endsWith('/'));
assert.equal(process.argv[3], '--disposable-db', 'Use um banco local descartável e confirme com --disposable-db.');
const password = process.env.DOIDOCOTA_QA_PASSWORD ?? randomBytes(20).toString('hex');
const username = 'qa_doido';
const now = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Sao_Paulo', year: 'numeric', month: '2-digit' }).format(new Date());
function offset(step) {
    const date = new Date(now + '-01T12:00:00Z');
    date.setUTCMonth(date.getUTCMonth() + step);
    return date.toISOString().slice(0, 7);
}
const previous = offset(-1);
const next = offset(1);
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAADwAAAA8CAIAAAC1nk4lAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAXElEQVRoge3OQQ3AIAAAMUDhNCECvfOwx5ElrYLO/ZzxN+t24AvpinRFuiJdka5IV6Qr0hXpinRFuiJdka5IV6Qr0hXpinRFuiJdka5IV6Qr0hXpinRFuiJdka68xMMB4B1X25IAAAAASUVORK5CYII=', 'base64');

function client() {
    let cookie = '';
    return async (route, data, accept) => {
        const headers = {};
        if (cookie) headers.Cookie = cookie;
        if (accept) headers.Accept = accept;
        const response = await fetch(new URL(route, base), {
            method: data ? 'POST' : 'GET',
            headers,
            body: data instanceof FormData ? data : data ? new URLSearchParams(data) : undefined,
            redirect: 'manual',
        });
        const updated = response.headers.get('set-cookie');
        if (updated) cookie = updated.split(';', 1)[0];
        return response;
    };
}
const anon = client();
const admin = client();
const csrfOf = html => {
    const match = html.match(/name="csrf" value="([a-f0-9]{64})"/);
    assert(match, 'Formulário sem CSRF');
    return match[1];
};
async function status(response, expected) {
    assert.equal(response.status, expected, `${response.url} deveria retornar ${expected}`);
    return response;
}
async function page(agent, route, expected = 200) {
    return (await status(await agent(route), expected)).text();
}
const adminRoutes = ['controle.php', 'contribuicoes.php', 'indicadores.php', 'pessoas.php', 'despesas.php', 'acesso.php'];
for (const route of adminRoutes) {
    const response = await status(await anon(route), 303);
    assert.equal(response.headers.get('location'), 'login.php');
    assert.equal(response.headers.get('x-robots-tag'), 'noindex, nofollow');
}
for (const route of ['.htaccess', '.git/config', '.git/HEAD', 'database/schema.sql', 'app/config.example.php', 'scripts/create-admin.php', 'scripts/test-http.mjs']) {
    await status(await anon(route), 403);
}
const empty = await page(anon, '');
assert.match(empty, /Sem cotas em atraso/);
assert.doesNotMatch(empty, /(?:login|controle|despesas|pessoas)\.php/i);
assert.equal((await anon('')).headers.has('set-cookie'), false);
await status(await anon('controle.php', { status: 'pago' }, 'application/json'), 401);
await status(await anon('sair.php'), 403);

const setup = await page(admin, 'login.php');
assert.match(setup, /Primeiro acesso/, 'O banco de QA precisa estar vazio.');
await status(await admin('login.php', { username, password }), 422);
await status(await admin('login.php', { username, password: 'curta', csrf: csrfOf(setup) }), 422);
const created = await status(await admin('login.php', { username, password, csrf: csrfOf(setup) }), 303);
assert.match(created.headers.get('set-cookie'), /HttpOnly/i);
assert.match(created.headers.get('set-cookie'), /SameSite=Lax/i);
const control = `controle.php?month=${now}`;
const people = `pessoas.php?month=${now}`;
const expenses = `despesas.php?month=${now}`;
const prevExpenses = `despesas.php?month=${previous}`;
const session = csrfOf(await page(admin, control));
assert.notEqual(session, csrfOf(setup));
const post = async (route, data, code = 303, agent = admin, csrf = session) => status(await agent(route, { ...data, csrf }), code);
const submitStatus = async (person, state, month = now, code = 200, csrf = session) => {
    const response = await status(await admin('controle.php', { csrf, month, person, status: state }, 'application/json'), code);
    return response.json();
};
const otherAdmin = client();
const login = await page(otherAdmin, 'login.php');
assert.doesNotMatch(login, /Primeiro acesso/);
await post('login.php', { username: "' OR 1=1 --", password }, 422, otherAdmin, csrfOf(login));
await post('login.php', { username, password: 'senha-incorreta-qa' }, 422, otherAdmin, csrfOf(login));
await post('login.php', { username, password }, 303, otherAdmin, csrfOf(login));
const otherSession = csrfOf(await page(otherAdmin, control));
console.log('OK mural anônimo, arquivos privados, primeiro acesso, sessão e login');

await post(people, { action: 'create', name: 'Sem token', joined: previous }, 422, admin, '');
await post(people, { action: 'create', name: 'Data errada', joined: '2026-13' }, 422);
const invalidUpload = new FormData();
for (const [key, value] of Object.entries({ action: 'create', name: 'Foto inválida', joined: previous, csrf: session })) invalidUpload.set(key, value);
invalidUpload.set('photo', new Blob(['<svg><script>0</script></svg>'], { type: 'image/png' }), 'enganosa.png');
await status(await admin(people, invalidUpload), 422);
invalidUpload.set('photo', new Blob([Buffer.alloc(5 * 1024 * 1024 + 1)], { type: 'image/png' }), 'grande.png');
assert.match(await (await status(await admin(people, invalidUpload), 422)).text(), /Envie uma foto de até 5 MB|excede o limite/);
const photoUpload = new FormData();
for (const [key, value] of Object.entries({ action: 'create', name: 'Alice Costa', joined: previous, csrf: session })) photoUpload.set(key, value);
photoUpload.set('photo', new Blob([png], { type: 'image/png' }), 'avatar.png');
await status(await admin(people, photoUpload), 303);
for (const name of ['Bruno Lima', 'Céu Rocha', 'Diego Freitas']) {
    await post(people, { action: 'create', name, joined: previous });
}
await post(people, { action: 'create', name: '<script>alert(1)</script>', joined: next });
const list = await page(admin, people);
assert.match(list, /&lt;script&gt;alert\(1\)&lt;\/script&gt;/);
assert.doesNotMatch(list, /<script>alert/);
const rows = [...(await page(admin, control)).matchAll(/data-person="([^"]+)"[\s\S]*?name="person" value="(\d+)"/g)];
assert.equal(rows.length, 4);
const ids = Object.fromEntries(rows.map(([, name, id]) => [name, id]));
const photoUrl = list.match(/photo\.php\?id=\d+&amp;v=[a-f0-9]+/)[0].replace('&amp;', '&');
const photo = await status(await anon(photoUrl), 200);
assert.equal(photo.headers.get('content-type'), 'image/webp');
assert.equal(Buffer.from(await photo.arrayBuffer()).toString('ascii', 8, 12), 'WEBP');
await status(await anon(photoUrl + '0'), 404);
await post(people, { action: 'edit', name: 'Alice Costa', id: ids['Alice Costa'], remove_photo: '1' });
await status(await anon(photoUrl), 404);
photoUpload.set('action', 'edit');
photoUpload.set('id', ids['Alice Costa']);
await status(await admin(people, photoUpload), 303);
const replacementUrl = (await page(admin, people)).match(/photo\.php\?id=\d+&amp;v=[a-f0-9]+/)[0].replace('&amp;', '&');
assert.notEqual(replacementUrl, photoUrl);
await status(await anon(replacementUrl), 200);
await status(await anon(photoUrl), 404);
await post(people, { action: 'edit', name: 'Céu da Rocha', id: ids['Céu Rocha'] });
await post(people, { action: 'archive', id: ids['Diego Freitas'], inactive_from: next });
assert.doesNotMatch(await page(admin, `controle.php?month=${next}`), /Diego Freitas/);
assert.match(await page(admin, control), /Diego Freitas/);
await post(people, { action: 'restore', id: ids['Diego Freitas'] });
assert.match(await page(admin, `controle.php?month=${next}`), /Diego Freitas/);
await submitStatus(ids['Alice Costa'], 'pago', offset(-2), 422);
console.log('OK cadastro, edição, arquivo, reativação, foto pública, upload inválido e escape HTML');

await post(prevExpenses, { action: 'create', description: 'Internet', amount: '12,50', quantity: '2', recurring: '1' });
await post(prevExpenses, { action: 'create', description: 'Material pontual', amount: '5,00', quantity: '1' });
await post(expenses, { action: 'create', description: 'Valor inválido', amount: '3,333', quantity: '1' }, 422);
await post(expenses, { action: 'create', description: 'Valor zero', amount: '0', quantity: '1' }, 422);
for (const quantity of ['0', '1.5', '10000', '']) {
    await post(expenses, { action: 'create', description: 'Quantidade inválida', amount: '10,00', quantity }, 422);
}
await Promise.all([
    post(expenses, { action: 'clone' }),
    post(expenses, { action: 'clone' }, 303, otherAdmin, otherSession),
]);
let expensePage = await page(admin, expenses);
assert.equal((expensePage.match(/<strong>Internet<\/strong>/g) ?? []).length, 1);
assert.doesNotMatch(expensePage, /Material pontual/);
assert.match(expensePage, /2 × R\$ 12,50/);
const expenseId = expensePage.match(/name="id" value="(\d+)"/)[1];
await post(expenses, { action: 'edit', id: expenseId, description: 'Internet', amount: '16,67', quantity: '3', recurring: '1' });
await post(expenses, { action: 'clone' });
expensePage = await page(admin, expenses);
assert.match(expensePage, /R\$ 50,01/);
assert.doesNotMatch(expensePage, /R\$ 12,50/);
await post(prevExpenses, { action: 'delete', id: expenseId });
assert.match(await page(admin, expenses), /Internet/);
await post(expenses, { action: 'create', description: 'Despesa temporária', amount: '9', quantity: '1' });
const temporaryId = (await page(admin, expenses)).match(/<strong>Despesa temporária<\/strong>[\s\S]*?name="id" value="(\d+)"/)[1];
await post(expenses, { action: 'delete', id: temporaryId });
assert.doesNotMatch(await page(admin, expenses), /Despesa temporária/);
await post(expenses, { action: 'create', description: 'Material novo', amount: '5', quantity: '2' });
assert.doesNotMatch(await page(admin, prevExpenses), /Material novo/);
console.log('OK preço unitário, quantidade, exclusão por competência e clonagem concorrente sem duplicação');

const alice = ids['Alice Costa'];
const bruno = ids['Bruno Lima'];
const ceu = ids['Céu Rocha'];
const diego = ids['Diego Freitas'];
const controlPost = (action, month, fields = {}, code = 303) => post('controle.php', { action, month, ...fields }, code);
const metric = (html, key) => html.match(new RegExp(`data-metric="${key}">([^<]+)<`))?.[1];
await submitStatus(alice, 'pago', now, 422);
await controlPost('quota', previous, { quota: '35' });
assert.match(await page(admin, control), /Cota vigente de R\$ 35,00/);
assert.equal((await submitStatus(alice, 'pago', previous)).metrics.collected, 'R$ 35,00');
await submitStatus(diego, 'pago', previous);
await submitStatus(ceu, 'isento', previous);
await controlPost('quota', previous, { quota: '40' });
assert.match(await page(admin, `controle.php?month=${previous}`), /Há cotas cumpridas neste mês/);
await controlPost('quota', now, { quota: '40' });
assert.match(await page(admin, control), /Cota vigente de R\$ 40,00/);
assert.match(await page(admin, `controle.php?month=${previous}`), /Cota vigente de R\$ 35,00/);
await submitStatus(alice, 'pago', now, 403, 'x');
await submitStatus(alice, 'invalido', now, 422);
await submitStatus(alice, 'pago', '2026-00', 422);
await submitStatus(4294967295, 'pago', now, 422);
assert.deepEqual((await submitStatus(alice, 'pago')).metrics, { collected: 'R$ 40,00', spent: 'R$ 60,01', net: '−R$ 20,01', opening: 'R$ 0,00', balance: '−R$ 20,01', pending: 'R$ 120,00', contribution_units: '0 unidades entregues', contribution_people: '0 contribuições' });
assert.equal((await submitStatus(alice, 'pago')).status, 'pago');
await submitStatus(alice, 'em_dia');
await submitStatus(alice, 'pago');
await submitStatus(bruno, 'devendo');
await post('controle.php', { person: ceu, month: now, status: 'devendo' });
const exempt = await submitStatus(diego, 'isento');
assert.equal(exempt.counts.isento, 1);
assert.equal(exempt.shares[diego], 'R$ 0,00');
assert.equal(exempt.metrics.pending, 'R$ 80,00');
assert.match(await page(admin, `controle.php?month=${next}`), /data-person="Diego Freitas" data-status="em_dia"/);
await post(people, { action: 'archive', id: alice, inactive_from: now });
assert.doesNotMatch(await page(admin, control), /data-person="Alice Costa"/);
assert.doesNotMatch(await page(admin, people), /<strong>Alice Costa<\/strong>/);
assert.match(await page(admin, people + '&view=inactive'), /<strong>Alice Costa<\/strong>/);
assert.equal(metric(await page(admin, control), 'collected'), 'R$ 40,00');
assert.doesNotMatch(await page(anon, ''), /Alice Costa/);
await post(people, { action: 'restore', id: alice });
await post(people, { action: 'archive', id: diego, inactive_from: next });
assert.doesNotMatch(await page(admin, `controle.php?month=${next}`), /Diego Freitas/);
const populated = await page(anon, '');
assert.match(populated, /data-carousel/);
assert.match(populated, /Céu da Rocha/);
assert.match(populated, /Cotas em atraso/);
assert.match(populated, /Isento/);
assert.doesNotMatch(populated, /(?:login|controle|despesas|pessoas)\.php|data-share=/i);
assert.match(populated, /data-wall-cash="collected">R\$ 40,00</);
assert.match(populated, /data-wall-cash="spent">R\$ 60,01</);
assert.match(populated, /data-wall-cash="surplus">R\$ 0,00</);
assert.match(populated, /data-wall-cash="shortfall">R\$ 20,01</);
assert.match(populated, /data-wall-cash="total">R\$ 40,00</);
assert.match(populated, /data-wall-opening>R\$ 0,00</);
await submitStatus(bruno, 'pago');
const surplusWall = await page(anon, '');
assert.match(surplusWall, /data-wall-cash="surplus">R\$ 19,99</);
assert.match(surplusWall, /data-wall-cash="shortfall">R\$ 0,00</);
await submitStatus(bruno, 'devendo');
console.log('OK cotas de R$ 35 e R$ 40 por vigência, status, isenção mensal e desativação futura');

const currentDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Sao_Paulo', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
const currentDate = new Date(currentDay + 'T12:00:00Z');
const dayBefore = new Date(currentDate);
dayBefore.setUTCDate(dayBefore.getUTCDate() - 1);
await controlPost('due_date', now, { due_date: next + '-10' });
assert.match(await page(admin, control), /dentro da competência selecionada/);
await controlPost('due_date', now, { due_date: now + '-32' });
assert.match(await page(admin, control), /dentro da competência selecionada/);
await controlPost('due_date', next, { due_date: next + '-12' });
assert.match(await page(admin, `controle.php?month=${next}`), new RegExp(`name="due_date" type="date" value="${next}-12"`));
await controlPost('due_date', now, { due_date: currentDay });
assert.equal((await submitStatus(bruno, 'devendo')).status, 'em_dia');
assert.equal((await submitStatus(alice, 'pago')).status, 'pago');
assert.equal((await submitStatus(diego, 'isento')).status, 'isento');
const reminderWall = await page(anon, '');
assert.match(reminderWall, /data-tone="em_dia"/);
assert.match(reminderWall, /Lembrete da cota/);
assert.match(reminderWall, /data-slide data-status="em_dia"/);
assert.doesNotMatch(reminderWall, /data-slide data-status="(?:pago|isento|devendo)"/);
if (dayBefore.toISOString().slice(0, 7) === now) {
    await controlPost('due_date', now, { due_date: dayBefore.toISOString().slice(0, 10) });
    assert.equal((await submitStatus(bruno, 'em_dia')).status, 'devendo');
    const overdueWall = await page(anon, '');
    assert.match(overdueWall, /data-tone="devendo"/);
    assert.match(overdueWall, /Cota vencida em/);
    assert.doesNotMatch(overdueWall, /data-slide data-status="em_dia"/);
}
assert.match(await page(admin, `controle.php?month=${next}`), new RegExp(`name="due_date" type="date" value="${next}-12"`));
console.log('OK vencimento por competência, validação da data, lembretes no prazo e atraso automático');

const productsPage = `contribuicoes.php?month=${now}&person=${ceu}`;
const saveProducts = (items, code = 303, agent = admin, csrf = session) => {
    const form = new FormData();
    for (const [key, value] of Object.entries({action:'save',person:ceu,csrf})) form.set(key, value);
    for (const item of items) {
        form.append('description[]', item[0]);
        form.append('quantity[]', item[1]);
    }
    return agent(productsPage, form).then(response => status(response, code));
};
const missingProducts = await submitStatus(ceu, 'contribuiu', now, 422);
assert.equal(missingProducts.contribution_url, productsPage);
const productRedirect = await post('controle.php', {month:now,person:ceu,status:'contribuiu'});
assert.equal(productRedirect.headers.get('location'), productsPage);
assert.match(await page(admin, productsPage), /Confirmar contribuição/);
await saveProducts([['Café — pacote 500 g','2']], 422, admin, '');
await saveProducts([], 422);
await saveProducts([['Café','0']], 422);
await saveProducts([['Café','1.5']], 422);
await saveProducts([['','2']], 422);
await saveProducts([['Café','10000']], 422);
await saveProducts([['a'.repeat(121),'2']], 422);
await saveProducts(Array.from({length:21}, () => ['Café','1']), 422);
await saveProducts([["<svg onload=alert(1)>", '1']]);
const escapedProduct = await page(admin, productsPage);
assert.match(escapedProduct, /&lt;svg onload=alert\(1\)&gt;/);
assert.doesNotMatch(escapedProduct, /<svg onload=alert/);
const escapedPublicProduct = await page(anon, '');
assert.match(escapedPublicProduct, /&lt;svg onload=alert\(1\)&gt;/);
assert.doesNotMatch(escapedPublicProduct, /<svg onload=alert/);
await saveProducts([["Café'); DROP TABLE people; --", '1']]);
assert.match(await page(admin, productsPage), /DROP TABLE people/);
await post(productsPage, {person:ceu,action:'remove'});
const removedProducts = await page(admin, control);
assert.equal(metric(removedProducts, 'contribution_units'), '0 unidades entregues');
assert.match(removedProducts, new RegExp(`data-person="Céu da Rocha" data-status="devendo"`));
await saveProducts([['Café — pacote 500 g','2']]);
let productData = await submitStatus(ceu, 'contribuiu');
assert.equal(productData.metrics.collected, 'R$ 40,00');
assert.equal(productData.metrics.spent, 'R$ 60,01');
assert.equal(productData.metrics.pending, 'R$ 40,00');
assert.equal(productData.metrics.contribution_units, '2 unidades entregues');
assert.equal(productData.counts.contribuiu, 1);
await saveProducts([['Café — pacote 500 g','2']]);
assert.match(await page(admin, productsPage), /Café — pacote 500 g/);
assert.equal((await submitStatus(ceu, 'contribuiu')).metrics.contribution_units, '2 unidades entregues');
await saveProducts([['Café — pacote 500 g','2'],['Açúcar — pacote 1 kg','1']]);
assert.equal((await submitStatus(ceu, 'contribuiu')).metrics.contribution_units, '3 unidades entregues');
await saveProducts([['Item inválido','0']], 422);
assert.equal((await submitStatus(ceu, 'contribuiu')).metrics.contribution_units, '3 unidades entregues');
await submitStatus(ceu, 'pago');
assert.equal((await submitStatus(ceu, 'pago')).metrics.contribution_units, '0 unidades entregues');
assert.equal((await submitStatus(ceu, 'pago')).metrics.collected, 'R$ 80,00');
await saveProducts([['Café — pacote 500 g','2']]);
const productsWall = await page(anon, '');
assert.match(productsWall, /data-wall-cash="products">2 un\.</);
assert.match(productsWall, new RegExp(`data-contribution-details="${ceu}"`));
assert.match(productsWall, /aria-label="Produtos entregues por Céu da Rocha"/);
assert.match(productsWall, /<dt>Café — pacote 500 g<\/dt><dd>2 un\.<\/dd>/);
assert.doesNotMatch(productsWall, /data-slide data-status="contribuiu"/);
const originalRevision = productsWall.match(/data-revision="([a-f0-9]+)"/)[1];
await saveProducts([['Café — pacote 1 kg','2']]);
const editedProductWall = await page(anon, '');
assert.match(editedProductWall, /<dt>Café — pacote 1 kg<\/dt><dd>2 un\.<\/dd>/);
assert.notEqual(editedProductWall.match(/data-revision="([a-f0-9]+)"/)[1], originalRevision);
await saveProducts([['Café — pacote 500 g','2']]);
await post(people, {action:'archive',id:ceu,inactive_from:now});
assert.doesNotMatch(await page(admin, control), /data-person="Céu da Rocha"/);
assert.equal(metric(await page(admin, control), 'contribution_units'), '2 unidades entregues');
assert.doesNotMatch(await page(anon, ''), /data-contribution-details=/);
await saveProducts([['Café','2']], 422);
await post(people, {action:'restore',id:ceu});
await controlPost('quota', now, {quota:'50'});
assert.match(await page(admin, control), /Há cotas cumpridas/);
console.log('OK contribuição por produtos, quantidades, edição, repetição, caixa e desativação com histórico');

await controlPost('close', now);
assert.match(await page(admin, control), /Feche primeiro/);
await controlPost('close', previous);
assert.match(await page(admin, `controle.php?month=${previous}`), /Consolide as despesas/);
await post(prevExpenses, { action: 'consolidate' });
await post(prevExpenses, { action: 'create', description: 'Alteração bloqueada', amount: '9', quantity: '1' }, 422);
await controlPost('close', previous);
assert.equal(metric(await page(admin, control), 'opening'), 'R$ 40,00');
const carriedWall = await page(anon, '');
assert.match(carriedWall, /data-wall-opening>R\$ 40,00</);
assert.match(carriedWall, /data-wall-cash="total">R\$ 80,00</);
assert.match(carriedWall, /data-wall-cash="shortfall">R\$ 20,01</);
await submitStatus(alice, 'devendo', previous, 422);
await post(prevExpenses, { action: 'reopen_expenses' }, 422);
await post(people, { action: 'create', name: 'Entrada bloqueada', joined: previous }, 422);
await post(expenses, { action: 'consolidate' });
await post(expenses, { action: 'reopen_expenses' });
await post(expenses, { action: 'consolidate' });
await controlPost('close', now);
assert.equal(metric(await page(admin, `controle.php?month=${next}`), 'opening'), 'R$ 19,99');
await saveProducts([['Café','3']], 422);
assert.match(await page(admin, productsPage), /Competência fechada/);
assert.equal(metric(await page(admin, control), 'contribution_units'), '2 unidades entregues');
await controlPost('due_date', now, { due_date: currentDay });
assert.match(await page(admin, control), /bloqueada pelo fechamento/);
assert.match(await page(admin, control), /Saldo transferido[^<]*<strong>R\$ 19,99/);
await controlPost('reopen', previous);
assert.match(await page(admin, `controle.php?month=${previous}`), /Reabra primeiro/);
await controlPost('reopen', now);
assert.equal(metric(await page(admin, `controle.php?month=${next}`), 'opening'), 'R$ 40,00');
await post(expenses, { action: 'reopen_expenses' });
await post(expenses, { action: 'create', description: 'Correção do caixa', amount: '30', quantity: '1' });
await post(expenses, { action: 'consolidate' });
await controlPost('close', now);
assert.equal(metric(await page(admin, `controle.php?month=${next}`), 'opening'), '−R$ 10,01');
await controlPost('close', next);
assert.match(await page(admin, `controle.php?month=${next}`), /disponível até a competência atual/);
console.log('OK consolidação, fechamentos em ordem, saldo positivo e negativo, bloqueios e reabertura');

const report = await page(admin, `indicadores.php?month=${now}`);
assert.match(report, /Evolução mensal/);
assert.match(report, /Situação das cotas/);
assert.match(report, /<th scope="col">Saldo de caixa<\/th>/);
assert.match(report, /R\$ 90,01/);
assert.match(report, /−R\$ 10,01/);
assert.match(report, /2 de 3 cotas cumpridas/);
await post(people, {action:'archive',id:alice,inactive_from:now});
assert.doesNotMatch(await page(admin, control), /data-person="Alice Costa"/);
assert.equal(metric(await page(admin, control), 'collected'), 'R$ 40,00');
await post(people, {action:'restore',id:alice});
assert.match(report, /<span>Correção do caixa<\/span>/);
assert.match(await page(admin, `indicadores.php?month=${previous}`), /R\$ 70,00/);
assert.doesNotMatch(await page(anon, ''), /indicadores\.php/);
console.log('OK indicadores protegidos, valores históricos, taxas e ranking mensal');

const wallSettings = 'acesso.php';
const visitor = client();
const otherVisitor = client();
const wallPassword = randomBytes(16).toString('hex');
const newWallPassword = randomBytes(16).toString('hex');
await post(wallSettings, { action: 'protect', password: 'curta', confirmation: 'curta' }, 422);
await post(wallSettings, { action: 'protect', password: wallPassword, confirmation: newWallPassword }, 422);
await post(wallSettings, { action: 'protect', password: wallPassword, confirmation: wallPassword }, 422, admin, '');
await post(wallSettings, { action: 'protect', password: wallPassword, confirmation: wallPassword });
let challenge = await page(visitor, '');
assert.match(challenge, /Mural protegido/);
assert.doesNotMatch(challenge, /Alice Costa|Céu da Rocha|data-carousel|data-wall-cash/);
await status(await visitor(replacementUrl), 404);
await status(await admin(replacementUrl), 200);
await post('', { password: wallPassword }, 422, visitor, '');
await post('', { password: 'senha-errada' }, 422, visitor, csrfOf(challenge));
await post('', { password: wallPassword }, 303, visitor, csrfOf(challenge));
assert.match(await page(visitor, ''), /Céu da Rocha/);
await status(await visitor(replacementUrl), 200);
await status(await visitor('controle.php'), 303);
assert.match(await page(otherVisitor, ''), /Mural protegido/);
await post(wallSettings, { action: 'protect', password: newWallPassword, confirmation: newWallPassword });
challenge = await page(visitor, '');
assert.match(challenge, /Mural protegido/);
await status(await visitor(replacementUrl), 404);
await post('', { password: wallPassword }, 422, visitor, csrfOf(challenge));
await post('', { password: newWallPassword }, 303, visitor, csrfOf(challenge));
assert.match(await page(visitor, ''), /Alice Costa/);
await post(wallSettings, { action: 'public' });
assert.match(await page(otherVisitor, ''), /Alice Costa/);
await status(await otherVisitor(replacementUrl), 200);
console.log('OK mural aberto, proteção por senha, troca, revogação, remoção e bloqueio de fotos diretas');

await post('sair.php', {}, 403, admin, 'x');
await post('sair.php', {});
await status(await admin('controle.php'), 303);
await status(await admin('controle.php', { csrf: session }, 'application/json'), 401);
const limiter = client();
const token = csrfOf(await page(limiter, 'login.php'));
for (let index = 0; index < 8; index++) {
    await post('login.php', { username, password: 'senha-incorreta-qa' }, 422, limiter, token);
}
const blocked = await post('login.php', { username, password }, 422, limiter, token);
assert.match(await blocked.text(), /Muitas tentativas/);
console.log('OK encerramento de sessão, proteção CSRF e limite de tentativas');
