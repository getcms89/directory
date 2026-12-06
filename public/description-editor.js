const tags = new Map([
    ['paragraph', 'p'],
    ['hardBreak', 'br'],
    ['bulletList', 'ul'],
    ['listItem', 'li'],
]);
const marks = new Map([
    ['bold', 'strong'],
    ['italic', 'em'],
    ['link', 'a'],
]);

function safeLink(value) {
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}

function renderNode(node) {
    if (node?.type === 'text' && typeof node.text === 'string') {
        let current = document.createTextNode(node.text);
        for (const mark of Array.isArray(node.marks) ? node.marks : []) {
            const tag = marks.get(mark?.type);
            if (!tag) continue;
            const wrapper = document.createElement(tag);
            if (tag === 'a') {
                const url = safeLink(mark.attrs?.href);
                if (!url) continue;
                wrapper.href = url;
            }
            wrapper.append(current);
            current = wrapper;
        }
        return current;
    }

    const tag = tags.get(node?.type);
    if (!tag) return document.createTextNode('');
    const element = document.createElement(tag);
    if (Array.isArray(node.content)) element.append(...node.content.map(renderNode));
    return element;
}

function readInline(node, marks = []) {
    if (node.nodeType === Node.TEXT_NODE) {
        const value = node.textContent.replaceAll('\u00a0', ' ');
        return value ? [{ type: 'text', text: value, ...(marks.length ? { marks } : {}) }] : [];
    }
    if (node.nodeType !== Node.ELEMENT_NODE) return [];
    if (node.tagName === 'BR') return [{ type: 'hardBreak' }];
    const type = { B: 'bold', STRONG: 'bold', I: 'italic', EM: 'italic' }[node.tagName];
    const href = node.tagName === 'A' ? safeLink(node.getAttribute('href')) : null;
    const formatting = type ? [...marks, { type }] : href ? [...marks, { type: 'link', attrs: { href } }] : marks;
    return [...node.childNodes].flatMap((child) => readInline(child, formatting));
}

function readBlocks(element) {
    const blocks = [];
    let line = [];
    function addParagraph() {
        if (line.length) blocks.push({ type: 'paragraph', content: line });
        line = [];
    }
    for (const node of element.childNodes) {
        if (['P', 'DIV'].includes(node.nodeName)) {
            addParagraph();
            const children = readBlocks(node);
            blocks.push(...(children.length ? children : [{ type: 'paragraph' }]));
        } else if (['UL', 'OL'].includes(node.nodeName)) {
            addParagraph();
            const items = [...node.children]
                .filter((child) => child.tagName === 'LI')
                .map((child) => ({
                    type: 'listItem',
                    content: readBlocks(child),
                }))
                .filter((item) => item.content.length);
            if (items.length) blocks.push({ type: 'bulletList', content: items });
        } else {
            line.push(...readInline(node));
        }
    }
    addParagraph();
    return blocks;
}

for (const widget of document.querySelectorAll('[data-directory-description-editor]')) {
    if (!document.queryCommandSupported?.('insertText') || widget.dataset.descriptionInvalid === 'true') continue;
    const fallback = widget.querySelector('[data-description-fallback]');
    const textarea = fallback.querySelector('textarea');
    const storage = widget.querySelector('input[type="hidden"]');
    const controls = widget.querySelector('[data-description-controls]');
    const content = widget.querySelector('[data-description-content]');
    const feedback = widget.querySelector('[data-description-feedback]');
    let selectionRange = null;

    let initial = null;
    try {
        initial = JSON.parse(storage.value);
    } catch {
        // A description saved as plain text has no formatting document.
    }
    if (initial?.type === 'doc' && Array.isArray(initial.content)) {
        content.append(...initial.content.map(renderNode));
    } else {
        const paragraph = document.createElement('p');
        textarea.value.split('\n').forEach((line, index) => {
            if (index) paragraph.append(document.createElement('br'));
            paragraph.append(document.createTextNode(line));
        });
        content.append(paragraph);
    }

    fallback.hidden = true;
    controls.hidden = false;
    textarea.removeAttribute('required');

    const sync = () => {
        textarea.value = content.innerText.trim();
        storage.value = JSON.stringify({ type: 'doc', version: 1, content: readBlocks(content) });
    };

    document.addEventListener('selectionchange', () => {
        const selection = document.getSelection();
        if (selection.rangeCount && content.contains(selection.anchorNode) && content.contains(selection.focusNode)) {
            selectionRange = selection.getRangeAt(0).cloneRange();
        }
    });
    content.addEventListener('input', sync);
    content.addEventListener('paste', (event) => {
        event.preventDefault();
        document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        sync();
    });
    content.addEventListener('drop', (event) => event.preventDefault());
    for (const button of controls.querySelectorAll('[data-description-command]')) {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            feedback.hidden = true;
            const command = button.dataset.descriptionCommand;
            const selection = document.getSelection();
            content.focus();
            if (selectionRange) {
                selection.removeAllRanges();
                selection.addRange(selectionRange);
            }
            let value = null;
            if (command === 'createLink') {
                if (selection.isCollapsed) {
                    feedback.textContent = widget.dataset.linkSelection;
                    feedback.hidden = false;
                    return;
                }
                const typed = window.prompt(widget.dataset.linkQuestion, 'https://');
                if (typed === null) return;
                value = safeLink(typed);
                if (!value) {
                    feedback.textContent = widget.dataset.linkQuestion;
                    feedback.hidden = false;
                    return;
                }
            }
            document.execCommand(command, false, value);
            sync();
        });
    }
}
