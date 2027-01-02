<script setup>
import DOMPurify from 'dompurify';
import MarkdownIt from 'markdown-it';
import { computed, onMounted, ref } from 'vue';

const props = defineProps({
    content: { type: String, required: true },
    reasoning: String,
});
const markdown = new MarkdownIt({ html: false, breaks: true });
markdown.renderer.rules.image = () => '';

const canRenderMarkdown = ref(false);

onMounted(() => {
    canRenderMarkdown.value = DOMPurify.isSupported === true;
});

const safeHtml = computed(() =>
    DOMPurify.sanitize(markdown.render(props.content), {
        ALLOWED_TAGS: [
            'p',
            'br',
            'strong',
            'em',
            's',
            'ul',
            'ol',
            'li',
            'blockquote',
            'pre',
            'code',
            'a',
            'h1',
            'h2',
            'h3',
            'h4',
            'h5',
            'h6',
            'hr',
            'table',
            'thead',
            'tbody',
            'tr',
            'th',
            'td',
        ],
        ALLOWED_ATTR: ['href', 'title'],
        ALLOWED_URI_REGEXP: /^https?:\/\//i,
    }),
);
</script>

<template>
    <div class="answer overflow-x-auto">
        <details
            v-if="reasoning?.trim()"
            class="mb-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-700"
        >
            <summary class="cursor-pointer font-semibold">Réflexion</summary>
            <p class="wrap-anywhere whitespace-pre-wrap">{{ reasoning }}</p>
        </details>
        <div v-if="canRenderMarkdown" v-html="safeHtml" />
        <div v-else class="whitespace-pre-wrap">{{ content }}</div>
    </div>
</template>

<style scoped>
.answer :deep(* + p),
.answer :deep(ul),
.answer :deep(ol),
.answer :deep(pre) {
    margin-top: 0.6rem;
}
.answer :deep(ul) {
    list-style: disc;
    padding-left: 1.5rem;
}
.answer :deep(ol) {
    list-style: decimal;
    padding-left: 1.5rem;
}
.answer :deep(a) {
    color: #1d4ed8;
    text-decoration: underline;
}
.answer :deep(pre) {
    overflow: auto;
    background: #f1f5f9;
    padding: 1rem;
}
.answer :deep(:is(h1, h2, h3, h4, h5, h6)) {
    font-weight: 700;
    margin-block: 0.6rem;
}
.answer :deep(:is(th, td)) {
    border: 1px solid #cbd5e1;
    padding: 0.3rem;
}
</style>
