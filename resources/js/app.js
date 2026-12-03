import './bootstrap';

// Alpine.js vine inclus în Livewire 3 – nu îl importăm separat.

// PWA: înregistrează service worker-ul (doar pe HTTPS sau localhost)
if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((err) => console.warn('[PWA] Service worker neînregistrat:', err));
    });
}

// PWA: buton „Instalează aplicația” (Android / Chrome desktop)
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    window.__installPrompt = event;
    window.dispatchEvent(new CustomEvent('pwa-installable'));
});

window.installPwa = async () => {
    const prompt = window.__installPrompt;
    if (!prompt) return;
    prompt.prompt();
    await prompt.userChoice;
    window.__installPrompt = null;
    window.dispatchEvent(new CustomEvent('pwa-installed'));
};

// ============================================================================
// Recepție din poză: coada offline (IndexedDB) + componenta Alpine a ecranului de fotografiere
// Pozele făcute fără semnal se păstrează pe telefon și se trimit automat când revine conexiunea.
// ============================================================================
const IDB_NAME = 'sitesupply';
const IDB_STORE = 'pending-uploads';

function idbOpen() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(IDB_NAME, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(IDB_STORE, { keyPath: 'id', autoIncrement: true });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function idbRun(mode, fn) {
    const db = await idbOpen();
    return new Promise((resolve, reject) => {
        const tx = db.transaction(IDB_STORE, mode);
        const result = fn(tx.objectStore(IDB_STORE));
        tx.oncomplete = () => resolve(result?.result ?? result);
        tx.onerror = () => reject(tx.error);
    });
}

const pendingUploads = {
    add: (item) => idbRun('readwrite', (store) => store.add(item)),
    all: () => idbRun('readonly', (store) => store.getAll()),
    remove: (id) => idbRun('readwrite', (store) => store.delete(id)),
    count: async () => (await pendingUploads.all()).length,
};

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function postDraft(url, item) {
    const form = new FormData();
    form.append('site_id', item.site_id);
    if (item.supplier_id) form.append('supplier_id', item.supplier_id);
    form.append('photo', item.file, item.name);

    return fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json' },
        body: form,
        credentials: 'same-origin',
    });
}

let flushing = false;
async function flushPendingUploads() {
    if (flushing || !navigator.onLine || !('indexedDB' in window)) return;
    flushing = true;
    try {
        for (const item of await pendingUploads.all()) {
            try {
                const response = await postDraft(item.url, item);
                if (response.status === 201 || response.status === 422) {
                    await pendingUploads.remove(item.id);   // 422 = date invalide, nu mai reîncercăm
                }
            } catch (e) {
                break;   // tot fără conexiune
            }
        }
    } finally {
        flushing = false;
        const count = await pendingUploads.count().catch(() => 0);
        window.dispatchEvent(new CustomEvent('sitesupply-pending', { detail: count }));
    }
}

window.addEventListener('online', flushPendingUploads);
window.addEventListener('load', () => setTimeout(flushPendingUploads, 1500));

/** Micșorează pozele mari înainte de trimitere (semnal slab pe șantier). */
async function shrinkImage(file, maxSide = 2200, quality = 0.82) {
    if (!file.type.startsWith('image/') || file.size < 1_500_000) return file;
    try {
        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) {
        return file;   // ex. HEIC pe Android: trimitem originalul
    }
}

window.sitesupplyCapture = (config) => ({
    siteId: config.site ?? '',
    supplierId: '',
    file: null,
    preview: null,
    sending: false,
    online: navigator.onLine,
    pending: 0,
    saved: false,
    error: null,

    async init() {
        window.addEventListener('online', () => (this.online = true));
        window.addEventListener('offline', () => (this.online = false));
        window.addEventListener('sitesupply-pending', (e) => (this.pending = e.detail));
        this.pending = await pendingUploads.count().catch(() => 0);
    },

    pick(event) {
        this.saved = false;
        this.error = null;
        this.file = event.target.files[0] ?? null;
        this.preview = this.file && this.file.type.startsWith('image/') ? URL.createObjectURL(this.file) : null;
    },

    reset() {
        this.file = null;
        this.preview = null;
        if (this.$refs.photo) this.$refs.photo.value = '';
    },

    async submit() {
        if (!this.siteId) return (this.error = 'Alege șantierul.');
        if (!this.file) return (this.error = 'Fotografiază avizul.');

        this.error = null;
        this.sending = true;
        const file = await shrinkImage(this.file);
        const item = { url: config.url, site_id: this.siteId, supplier_id: this.supplierId, file, name: file.name, created_at: Date.now() };

        const queue = async () => {
            await pendingUploads.add(item);
            this.pending = await pendingUploads.count();
            this.saved = true;
            this.reset();
        };

        try {
            if (!navigator.onLine) {
                await queue();
                return;
            }

            const response = await postDraft(config.url, item);

            if (response.status === 201) {
                const data = await response.json();
                window.location.href = data.url;
                return;
            }
            if (response.status === 422) {
                const data = await response.json();
                this.error = Object.values(data.errors ?? {}).flat()[0] ?? 'Date invalide.';
                return;
            }
            if (response.status === 419) {
                this.error = 'Sesiunea a expirat. Reîncarcă pagina și încearcă din nou.';
                return;
            }
            throw new Error('HTTP ' + response.status);
        } catch (e) {
            await queue();   // fără conexiune sau server indisponibil: păstrăm poza pentru mai târziu
        } finally {
            this.sending = false;
        }
    },
});

// ============================================================================
// Alegere material cu căutare (comenzi, necesar). Lista vine o singură dată pe pagină în window.__ssProducts.
// ============================================================================
const ssNormalize = (text) => (text ?? '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();

window.ssProductPicker = (config) => ({
    value: config.value,
    query: config.label ?? '',
    label: config.label ?? '',
    open: false,
    highlighted: 0,

    get products() {
        return window.__ssProducts ?? [];
    },

    init() {
        this.$watch('value', () => this.syncLabel());
    },

    syncLabel(retry = true) {
        const product = this.products.find((p) => String(p.id) === String(this.value));
        if (!product && this.value && retry) return setTimeout(() => this.syncLabel(false), 80);   // material abia creat
        this.label = product ? product.label : '';
        this.query = this.label;
    },

    get results() {
        const q = ssNormalize(this.query);
        if (!q || this.query === this.label) return this.products.slice(0, 50);
        const terms = q.split(' ');
        return this.products.filter((p) => terms.every((t) => p.search.includes(t))).slice(0, 50);
    },

    show() {
        this.open = true;
        this.highlighted = 0;
    },

    move(step) {
        if (!this.open) return this.show();
        const max = this.results.length - 1;
        this.highlighted = Math.max(0, Math.min(max, this.highlighted + step));
        this.$nextTick(() => this.$refs.list?.children[this.highlighted]?.scrollIntoView({ block: 'nearest' }));
    },

    choose(product) {
        if (!product) return;
        this.value = String(product.id);
        this.label = product.label;
        this.query = product.label;
        this.open = false;
    },

    close() {
        this.open = false;
        this.query = this.label;   // textul neales revine la materialul selectat
    },
});

// „Marfă fără comandă” la recepție: căutare în materialele comandate / catalog (window.__ssExtraProducts)
window.ssExtraPicker = (index) => ({
    query: '',
    open: false,
    highlighted: 0,

    get results() {
        const list = window.__ssExtraProducts ?? [];
        const q = ssNormalize(this.query);
        if (!q) return list.filter((p) => p.ordered_here).slice(0, 30);
        const terms = q.split(' ');
        return list.filter((p) => terms.every((t) => p.search.includes(t))).slice(0, 30);
    },

    show() {
        this.open = true;
        this.highlighted = 0;
    },

    move(step) {
        if (!this.open) return this.show();
        this.highlighted = Math.max(0, Math.min(this.results.length - 1, this.highlighted + step));
        this.$nextTick(() => this.$refs.list?.children[this.highlighted]?.scrollIntoView({ block: 'nearest' }));
    },

    choose(product) {
        if (!product) return;
        this.open = false;
        this.$wire.pickExtraProduct(index, product.id);
    },
});

// material creat din fereastra „Material nou” → îl adăugăm în lista de căutare a paginii
window.addEventListener('ss-product-added', (event) => {
    const product = event.detail?.product ?? event.detail?.[0]?.product;
    if (product) window.__ssProducts = [product, ...(window.__ssProducts ?? []).filter((p) => p.id !== product.id)];
});

// Încărcare fișiere: trimite la /fisiere/incarca, apoi pune jetonul în proprietatea Livewire.
// (înlocuiește upload-ul temporar Livewire, care pe unele hostinguri rămâne blocat)
window.ssUpload = ({ field, kind, multiple, url }) => ({
    names: [],
    uploading: false,
    done: false,
    progress: 0,
    error: null,

    async send(fileList) {
        const files = Array.from(fileList || []);
        if (!files.length) return;

        this.error = null;
        this.done = false;
        this.uploading = true;
        this.progress = 0;
        this.names = files.map((f) => f.name);

        try {
            const tokens = [];
            for (let i = 0; i < files.length; i++) {
                tokens.push(await this.post(files[i], i, files.length));
            }
            if (field) await this.$wire.set(field, multiple ? tokens : tokens[0]);
            this.done = true;
        } catch (e) {
            this.error = e.message || 'Fișierul nu a putut fi încărcat.';
            this.names = [];
            if (field) this.$wire.set(field, multiple ? [] : null);
        } finally {
            this.uploading = false;
            if (this.$refs.input) this.$refs.input.value = '';
        }
    },

    post(file, index, total) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            xhr.open('POST', url);
            xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]')?.content ?? '');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.upload.onprogress = (e) => {
                if (e.lengthComputable) this.progress = Math.round(((index + e.loaded / e.total) / total) * 100);
            };
            xhr.onload = () => {
                let data = {};
                try { data = JSON.parse(xhr.responseText); } catch (_) {}
                if (xhr.status >= 200 && xhr.status < 300 && data.token) return resolve(data.token);
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                const byStatus = { 413: 'Fișierul e prea mare pentru server.', 419: 'Sesiunea a expirat. Reîncarcă pagina.', 401: 'Nu mai ești autentificat. Reîncarcă pagina.' };
                reject(new Error(first || data.message || byStatus[xhr.status] || `Eroare la încărcare (${xhr.status}).`));
            };
            xhr.onerror = () => reject(new Error('Fără conexiune. Încearcă din nou.'));

            const form = new FormData();
            form.append('file', file);
            form.append('kind', kind);
            xhr.send(form);
        });
    },
});
