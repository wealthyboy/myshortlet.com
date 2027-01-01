/* AVM letter editor and A4 preview. All preview HTML passes an allow-list. */
(() => {
    'use strict';
    const configNode = document.getElementById('letter-config');
    if (!configNode) return;
    const config = JSON.parse(configNode.textContent);
    const $ = id => document.getElementById(id);
    const form = $(config.mode === 'settings' ? 'letterhead-form' : 'letter-form');
    const preview = $('letter-preview');
    const warning = $('preview-warning');
    let editor = null, dirty = false, timer, urls = {...config.urls};
    const blobs = {};
    const loadedImages = new Set();
    const value = id => $(id) ? $(id).value.trim() : '';
    const checked = id => Boolean($(id) && $(id).checked);
    const textElement = (tag, text, cls) => {
        const el = document.createElement(tag);
        el.textContent = text || '';
        if (cls) el.className = cls;
        return el;
    };

    function safeHtml(html) {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const allowed = new Set(['P','BR','STRONG','B','EM','I','U','S','OL','UL','LI','H2','H3','BLOCKQUOTE','A','SPAN']);
        const blocked = new Set(['SCRIPT','STYLE','IFRAME','OBJECT','EMBED','SVG','MATH','TEMPLATE','FORM','INPUT','BUTTON','IMG','VIDEO','AUDIO']);
        function clean(parent) {
            for (const node of parent.childNodes) {
                if (node.nodeType === Node.TEXT_NODE) node.textContent = node.textContent.replace(/\u00a0/g, ' ');
            }
            for (const el of Array.from(parent.children)) {
                if (blocked.has(el.tagName)) { el.remove(); continue; }
                clean(el);
                if (!allowed.has(el.tagName)) { el.replaceWith(...el.childNodes); continue; }
                const align = el.style.textAlign, indent = el.style.marginLeft;
                const classes = Array.from(el.classList), href = el.getAttribute('href') || '';
                for (const attr of Array.from(el.attributes)) el.removeAttribute(attr.name);
                if (['left','center','right','justify'].includes(align)) el.style.textAlign = align;
                if (/^(?:0|[1-9][0-9]{0,2})(?:px|em)$/.test(indent)) el.style.marginLeft = indent;
                for (const cls of classes) {
                    const a = cls.match(/^ql-align-(center|right|justify)$/), i = cls.match(/^ql-indent-([1-8])$/);
                    if (a) el.style.textAlign = a[1];
                    if (i) el.style.marginLeft = (Number(i[1]) * 3) + 'em';
                }
                if (el.tagName === 'A' && /^(https?:\/\/|mailto:)[^\s<>]+$/i.test(href)) {
                    el.setAttribute('href', href); el.setAttribute('rel', 'noopener noreferrer');
                }
            }
        }
        clean(doc.body);
        return doc.body.innerHTML;
    }

    function bodyHtml() {
        if (editor) return safeHtml(editor.getSemanticHTML());
        const field = $('letter-body');
        return field.value.split('\n').map(line => textElement('span', line).innerHTML).join('<br>');
    }

    function branding() {
        if (config.mode === 'settings') {
            const result = {...config.branding};
            for (const key of ['company_name','address','email','phone','signer_name','signer_title']) result[key] = value(key);
            for (const [key, min, max] of [['top_mm',20,90],['bottom_mm',15,70],['side_mm',12,35]]) result[key] = Math.max(min, Math.min(max, Number(value(key)) || min));
            urls = {...config.urls};
            for (const type of ['letterhead','signature','stamp']) {
                if (checked('remove_' + type)) urls[type] = null;
                if (blobs[type]) urls[type] = blobs[type];
            }
            return result;
        }
        const current = checked('use_current_branding');
        urls = {...(current ? config.currentUrls : config.urls)};
        return current ? config.currentBranding : config.branding;
    }

    function image(url, cls) {
        const img = document.createElement('img');
        img.className = cls; img.src = url; img.alt = cls === 'paper-bg' ? 'Letterhead' : cls;
        img.addEventListener('load', () => {
            if (!loadedImages.has(url)) { loadedImages.add(url); schedule(); }
        }, {once:true});
        img.addEventListener('error', () => { warning.textContent = 'A saved image could not be loaded. Check Letterhead Settings before downloading.'; });
        return img;
    }

    function render() {
        const b = branding();
        warning.textContent = '';
        preview.replaceChildren();
        const nodes = [];
        const sample = config.mode === 'settings';
        if (!urls.letterhead) nodes.push(textElement('div', b.company_name, 'fallback'));
        nodes.push(textElement('div', [b.company_name,b.address,b.email,b.phone].filter(Boolean).join('\n'), 'sender'));
        const date = sample ? new Date() : new Date(value('date') + 'T12:00:00');
        nodes.push(textElement('div', isNaN(date.getTime()) ? '' : date.toLocaleDateString('en-GB',{day:'numeric',month:'long',year:'numeric'}), 'letter-date'));
        nodes.push(textElement('div', sample ? 'The Managing Director\nRecipient Company\nStreet address, City' : value('recipient'), 'recipient'));
        nodes.push(textElement('div', sample ? 'Sample letter subject' : value('subject'), 'subject'));
        const body = document.createElement('div');
        body.innerHTML = sample ? '<p>Dear Sir/Madam,</p><p>Your letter will appear here on the saved letterheaded paper. Adjust the margins to keep your writing clear of the header and footer.</p>' : bodyHtml();
        nodes.push(...Array.from(body.childNodes).filter(n => n.nodeType !== Node.TEXT_NODE || n.textContent.trim()));
        const closing = textElement('div', '', 'closing');
        closing.appendChild(textElement('div', sample ? 'Yours faithfully,' : value('closing')));
        if (urls.signature && (sample || checked('show_signature'))) closing.appendChild(image(urls.signature, 'signature'));
        if (urls.stamp && (sample || checked('show_stamp'))) closing.appendChild(image(urls.stamp, 'stamp'));
        const signer = textElement('div', sample ? b.signer_name : (value('signer_name') || b.signer_name));
        signer.style.fontWeight = 'bold'; closing.appendChild(signer);
        closing.appendChild(textElement('div', sample ? b.signer_title : (value('signer_title') || b.signer_title)));
        nodes.push(closing);
        if (!sample) {
            $('sender-details').textContent = [b.company_name,b.address,b.email,b.phone].filter(Boolean).join('\n');
            $('asset-status').textContent = ['signature','stamp'].filter(t => !urls[t]).map(t => 'No ' + t + ' saved.').join(' ');
        }
        paginate(nodes, b);
    }

    // Split an oversized text block with DOM ranges, retaining inline formatting.
    function splitBlock(node, content) {
        if (!node.textContent.length) return null;
        const length = node.textContent.length;
        function parts(offset) {
            const walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT);
            let text, remaining = offset;
            while ((text = walker.nextNode())) {
                if (remaining <= text.length) break;
                remaining -= text.length;
            }
            if (!text) return null;
            const range = document.createRange(); range.selectNodeContents(node); range.setEnd(text, remaining);
            const head = node.nodeType === Node.TEXT_NODE ? document.createElement('span') : node.cloneNode(false);
            head.appendChild(range.cloneContents());
            range.selectNodeContents(node); range.setStart(text, remaining);
            const tail = node.nodeType === Node.TEXT_NODE ? document.createElement('span') : node.cloneNode(false);
            tail.appendChild(range.cloneContents());
            return [head, tail];
        }
        // Wrapping plain text gives Range a parent to split consistently.
        if (node.nodeType === Node.TEXT_NODE) { const span = document.createElement('span'); span.textContent = node.textContent; node = span; }
        let low = 1, high = length - 1, best = 0;
        while (low <= high) {
            const mid = Math.floor((low + high) / 2), pair = parts(mid);
            content.appendChild(pair[0]);
            const fits = content.scrollHeight <= content.clientHeight + 1;
            pair[0].remove();
            if (fits) { best = mid; low = mid + 1; } else high = mid - 1;
        }
        if (!best) return null;
        const whitespace = node.textContent.lastIndexOf(' ', best);
        if (whitespace > best * .7) best = whitespace + 1;
        return parts(best);
    }

    function paginate(nodes, b) {
        let content, pages = 0;
        function page() {
            const paper = document.createElement('div'); paper.className = 'avm-letter-page';
            if (urls.letterhead) paper.appendChild(image(urls.letterhead, 'paper-bg'));
            content = document.createElement('div'); content.className = 'paper-content';
            content.style.top = (Number(b.top_mm) / 297 * 1123) + 'px';
            content.style.bottom = (Number(b.bottom_mm) / 297 * 1123) + 'px';
            content.style.left = content.style.right = (Number(b.side_mm) / 210 * 794) + 'px';
            paper.appendChild(content); preview.appendChild(paper); pages++;
        }
        page();
        const queue = [...nodes];
        while (queue.length && pages <= 100) {
            const node = queue.shift();
            content.appendChild(node);
            if (content.scrollHeight <= content.clientHeight + 1) continue;
            node.remove();
            if (content.childNodes.length) { page(); queue.unshift(node); continue; }
            const split = splitBlock(node, content);
            if (split) { content.appendChild(split[0]); page(); queue.unshift(split[1]); }
            else { content.appendChild(node); warning.textContent = 'A block exceeds the printable area. Reduce the margins or shorten that block before exporting.'; page(); }
        }
        if (queue.length) warning.textContent = 'Preview limit reached. Shorten the letter before exporting.';
    }

    function schedule() { clearTimeout(timer); timer = setTimeout(render, 120); }
    form.addEventListener('input', () => {
        dirty = true;
        if ($('save-status')) $('save-status').textContent = 'Unsaved changes — save the letter before downloading its PDF.';
        schedule();
    });
    form.addEventListener('change', schedule);
    if (config.mode === 'settings') {
        for (const type of ['letterhead','signature','stamp']) {
            $(type + '_file').addEventListener('change', event => {
                if (blobs[type]) URL.revokeObjectURL(blobs[type]);
                delete blobs[type];
                const file = event.target.files[0];
                if (file && ['image/png','image/jpeg','image/webp'].includes(file.type)) blobs[type] = URL.createObjectURL(file);
                schedule();
            });
        }
    } else {
        const field = $('letter-body');
        try {
            if (!window.Quill) throw new Error('Editor unavailable');
            $('rich-editor').hidden = false;
            editor = new Quill('#rich-editor', {theme:'snow', formats:['header','bold','italic','underline','strike','align','list','indent','blockquote','link'], modules:{toolbar:[[{header:[2,3,false]}],['bold','italic','underline'],[{align:[]}],[{list:'ordered'},{list:'bullet'}],[{indent:'-1'},{indent:'+1'}],['link','clean']]}});
            editor.clipboard.dangerouslyPasteHTML(safeHtml(config.body || ''));
            field.hidden = true; field.required = false;
            editor.on('text-change', () => { dirty = true; $('save-status').textContent = 'Unsaved changes — save before downloading.'; schedule(); });
            $('editor-status').textContent = 'Formatting appears in the preview and PDF.';
        } catch (error) {
            editor = null; $('rich-editor').hidden = true;
            // Display readable plain text if the local editor asset is unavailable.
            const parsed = new DOMParser().parseFromString((config.body || '').replace(/<\/p>/gi,'</p>\n').replace(/<br\s*\/?\s*>/gi,'\n'),'text/html');
            field.value = parsed.body.textContent; field.hidden = false; field.required = true;
            $('editor-status').textContent = 'Formatting tools are unavailable. You can still write and save plain text.';
        }
        form.addEventListener('submit', event => {
            const html = bodyHtml();
            const parsed = new DOMParser().parseFromString(html,'text/html');
            if (!parsed.body.textContent.replace(/\u00a0/g,' ').trim() || html.length > 30000) {
                event.preventDefault(); $('editor-status').textContent = 'Enter a letter body of up to 30,000 formatted characters.';
                if (editor) editor.focus(); else field.focus();
                return;
            }
            if (editor) field.value = html;
        });
        if ($('pdf-download')) $('pdf-download').addEventListener('click', event => {
            if (dirty) { event.preventDefault(); $('save-status').textContent = 'Please save your changes first, then download the PDF.'; }
        });
    }
    render();
})();
