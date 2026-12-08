/**
 * Insurance claim: send the documents themselves (PDF files), never links.
 * The tax invoice / satisfaction note are turned into PDFs here in the browser from their print pages;
 * uploaded files (EFD receipt, signed note…) are fetched as they are. Then the phone / computer share
 * sheet hands the files to WhatsApp or Mail. Where sharing files is not possible, they are downloaded
 * and WhatsApp / the mail app opens with the message, ready for you to attach them.
 */

async function pageToPdf(url, filename) {
    const [{ default: html2canvas }, { jsPDF }] = await Promise.all([import('html2canvas'), import('jspdf')]);
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:900px;height:1300px;border:0;';
    document.body.appendChild(frame);
    try {
        await new Promise((resolve, reject) => {
            frame.onload = resolve;
            frame.onerror = reject;
            frame.src = url;
        });
        const doc = frame.contentDocument;
        await doc.fonts?.ready;
        await Promise.all([...doc.images].map((img) => (img.complete ? null : new Promise((r) => { img.onload = img.onerror = r; }))));
        const page = doc.querySelector('.page');
        // drawings such as the rubber stamp (curved text) are turned into pictures first, so they come out whole
        await Promise.all([...page.querySelectorAll('svg')].map((svg) => new Promise((resolve) => {
            const box = svg.getBoundingClientRect();
            const clone = svg.cloneNode(true);
            clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            clone.setAttribute('width', box.width);
            clone.setAttribute('height', box.height);
            const img = doc.createElement('img');
            img.setAttribute('style', (svg.getAttribute('style') || '') + ';mix-blend-mode:normal');
            img.style.width = box.width + 'px';
            img.style.height = box.height + 'px';
            img.onload = img.onerror = resolve;
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(clone));
            svg.replaceWith(img);
        })));
        doc.querySelectorAll('.no-print').forEach((el) => (el.style.display = 'none'));
        page.style.margin = '0';
        page.style.boxShadow = 'none';
        const canvas = await html2canvas(page, { scale: 2, backgroundColor: '#ffffff', useCORS: true, logging: false });
        const pdf = new jsPDF({ unit: 'mm', format: 'a4', compress: true });
        const w = 210;
        const h = Math.min(297, (canvas.height * w) / canvas.width);
        pdf.addImage(canvas.toDataURL('image/jpeg', 0.9), 'JPEG', 0, 0, w, h);
        return new File([pdf.output('blob')], filename, { type: 'application/pdf' });
    } finally {
        frame.remove();
    }
}

async function fetchFile(url, filename) {
    const res = await fetch(url, { credentials: 'same-origin' });
    if (!res.ok) throw new Error('Could not open ' + filename);
    const blob = await res.blob();
    return new File([blob], filename, { type: blob.type || 'application/octet-stream' });
}

function download(file) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(file);
    a.download = file.name;
    document.body.appendChild(a);
    a.click();
    setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 2000);
}

/**
 * opts = { items: [{kind: 'page'|'file', url, name}], text, via: 'whatsapp'|'email'|'download', waUrl, mailUrl }
 * returns 'shared' | 'downloaded' | 'cancelled'
 */
window.ajClaimShare = async function (opts) {
    const files = [];
    for (const it of opts.items) {
        files.push(it.kind === 'page' ? await pageToPdf(it.url, it.name) : await fetchFile(it.url, it.name));
    }
    if (opts.via !== 'download' && navigator.canShare && navigator.canShare({ files })) {
        try {
            await navigator.share({ files, text: opts.text, title: opts.title || '' });
            return 'shared';
        } catch (e) {
            if (e && e.name === 'AbortError') return 'cancelled';
        }
    }
    // no file sharing here: download the files, then open WhatsApp / mail with the message to attach them to
    files.forEach(download);
    if (opts.via === 'whatsapp' && opts.waUrl) window.open(opts.waUrl, '_blank', 'noopener');
    if (opts.via === 'email' && opts.mailUrl) window.location.href = opts.mailUrl;
    return 'downloaded';
};
