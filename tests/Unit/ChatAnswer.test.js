import { expect, test } from 'vite-plus/test';
import { h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import ChatAnswer from '../../resources/js/components/ChatAnswer.vue';

test('le serveur affiche le Markdown comme du texte échappé sans DOM', async () => {
    expect(typeof document).toBe('undefined');
    const content = [
        '**Conseil**',
        '<script>alert(1)</script>',
        '<img src="photo.png">',
        '![photo](https://example.org/photo.png)',
        '[lien](javascript:alert(1))',
    ].join('\n');

    const html = await renderToString(h(ChatAnswer, { content }));

    expect(html).toContain('**Conseil**');
    expect(html).toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
    expect(html).toContain('&lt;img');
    expect(html).not.toMatch(/<(script|img|a|strong)\b/i);
});
