import { afterEach, expect, test } from 'vite-plus/test';
import { createApp, h, nextTick, ref } from 'vue';
import ChatAnswer from '../../resources/js/components/ChatAnswer.vue';
import fragments from './ChatAnswer.fragments.json';

const content = ref('');
const root = document.createElement('div');
let app;

async function display(text) {
    content.value = text;
    if (!app) {
        document.body.append(root);
        app = createApp(() => h(ChatAnswer, { content: content.value }));
        app.mount(root);
    }
    await nextTick();
}

afterEach(() => {
    app?.unmount();
    app = undefined;
    root.remove();
    delete window.markdownExecuted;
});

function checkSafety() {
    expect(
        root.querySelector(
            'script, img, svg, iframe, object, embed, picture, source',
        ),
    ).toBeNull();
    for (const element of root.querySelectorAll('*')) {
        expect(
            element
                .getAttributeNames()
                .filter((name) => /^(on|style$|src|xlink)/i.test(name)),
        ).toEqual([]);
    }
    for (const link of root.querySelectorAll('a[href]')) {
        expect(link.protocol).toMatch(/^https?:$/);
    }
    expect(window.markdownExecuted).toBeUndefined();
}

test('affiche les titres, le gras, les listes et les liens HTTPS', async () => {
    await display(fragments.join(''));
    expect(root.querySelector('h2')?.textContent).toBe('Entretien');
    expect(root.querySelector('strong')?.textContent).toBe('Conseil');
    expect(root.querySelectorAll('ul li')).toHaveLength(2);
    expect(root.querySelector('a')?.href).toBe('https://example.org/guide');
});

test('neutralise les scripts, les liens et les attributs dangereux', async () => {
    await display(fragments.join(''));
    for (const element of root.querySelectorAll('*')) {
        for (const event of ['mouseover', 'error', 'load']) {
            element.dispatchEvent(new Event(event));
        }
    }
    checkSafety();
});

test('ne crée ni ne charge les images HTML ou Markdown', async () => {
    await display(fragments.join(''));
    checkSafety();
    await checkImageRequests();
});

async function checkImageRequests() {
    const control = new Image();
    await new Promise((resolve) => {
        control.onload = control.onerror = resolve;
        control.src = '/favicon.svg?chat-control=' + performance.now();
    });
    const requests = performance
        .getEntriesByType('resource')
        .map((entry) => entry.name);
    expect(requests).toContain(control.src);
    expect(requests.filter((url) => url.includes('chat-image='))).toEqual([]);
}

test('protège chaque fragment puis la réponse remontée depuis l’historique', async () => {
    let text = '';
    for (const fragment of fragments) {
        text += fragment;
        await display(text);
        checkSafety();
    }
    const rendered = root.innerHTML;
    app.unmount();
    app = undefined;
    await display(fragments.join(''));
    checkSafety();
    expect(root.innerHTML).toBe(rendered);
    await checkImageRequests();
});
