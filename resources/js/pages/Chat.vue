<script setup>
import { Form, Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { useStream } from '@laravel/stream-vue';
import { BriefcaseBusiness, Menu, Plus, Send, Sparkles } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import ChatAnswer from '@/components/ChatAnswer.vue';
import { logout } from '@/routes';
import { show, store as createConversation } from '@/routes/conversations';
import { edit as editInstructions } from '@/routes/instructions';
import { store, stream } from '@/routes/messages';
import { edit } from '@/routes/profile';

const props = defineProps({
    conversations: Array,
    current: Object,
    messages: Array,
    totalCostMicroUsd: Number,
    hasMissingCosts: Boolean,
    models: Object,
    defaultModel: String,
});
const threadProps = ['messages', 'totalCostMicroUsd', 'hasMissingCosts'];
const dollars = new Intl.NumberFormat('fr-FR', {
    minimumFractionDigits: 6,
    maximumFractionDigits: 6,
});
function formatCost(microUsd) {
    return dollars.format(microUsd / 1_000_000) + ' $';
}
const selectedModel = ref(props.defaultModel);
const user = usePage().props.auth.user;
const menu = ref(false);
const thread = ref(null);
const last = computed(() => props.messages.at(-1));
const failed = ref(false);
const active = ref(false);
const waiting = computed(
    () => !active.value && last.value?.status === 'streaming',
);
const { start, stop } = usePoll(
    3000,
    { only: threadProps },
    { autoStart: false },
);
watch(waiting, (pending) => (pending ? start() : stop()));
const url = computed(() =>
    props.current && last.value
        ? stream.url([props.current.id, last.value.id])
        : '',
);

const answer = ref('');
const reasoning = ref('');
let partialLine = '';

const { send, clearData } = useStream(url, {
    headers: { Accept: 'application/json' },
    onData(chunk) {
        const lines = (partialLine + chunk).split('\n');
        partialLine = lines.pop();
        for (const line of lines) {
            const event = JSON.parse(line);
            if (event.type === 'reasoning') {
                reasoning.value += event.delta;
            } else if (event.type === 'text') {
                answer.value += event.delta;
            }
        }
    },
    onError: () => {
        failed.value = true;
    },
    onFinish: () => {
        router.reload({
            only: [...threadProps, 'models'],
            onFinish: () => {
                active.value = false;
                clearData();
            },
        });
    },
});

function scrollToEnd() {
    if (thread.value) {
        thread.value.scrollTop = thread.value.scrollHeight;
    }
}

function requestReply() {
    if (!active.value) {
        failed.value = false;
        partialLine = '';
        answer.value = '';
        reasoning.value = '';
        active.value = true;
        send();
    }
}

function startReply() {
    if (last.value?.status === 'pending') {
        requestReply();
    }
}

onMounted(() => {
    scrollToEnd();
    if (waiting.value) {
        start();
    }
    startReply();
});
watch(last, startReply, { flush: 'post' });
watch([answer, last], scrollToEnd, { flush: 'post' });

function submitOnEnter(event) {
    if (!event.shiftKey && !event.isComposing) {
        event.preventDefault();
        if (!active.value && !waiting.value) {
            event.target.form.requestSubmit();
        }
    }
}
</script>

<template>
    <div class="flex h-dvh bg-slate-100 text-slate-900">
        <Head title="Assistant" />
        <button
            v-if="menu"
            class="fixed inset-0 z-10 bg-slate-950/30 md:hidden"
            aria-label="Fermer le menu"
            @click="menu = false"
        />
        <aside
            :class="menu ? 'flex' : 'hidden'"
            class="fixed z-20 h-full w-72 flex-col gap-6 border-r border-slate-200 bg-white p-5 md:static md:flex"
        >
            <div
                class="flex items-center gap-2 text-xl font-bold tracking-tight text-blue-950"
            >
                <BriefcaseBusiness class="text-blue-700" /> CareerAssistant
            </div>
            <Form
                v-bind="createConversation.form()"
                v-slot="{ processing }"
                @success="menu = false"
            >
                <button
                    :disabled="processing || active"
                    class="flex w-full items-center justify-center gap-2 rounded-xl bg-blue-700 py-3 font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                >
                    <Plus :size="18" /> Nouvelle conversation
                </button>
            </Form>
            <nav
                class="min-h-0 flex-1 overflow-y-auto"
                aria-label="Conversations récentes"
            >
                <h2
                    class="mb-3 text-xs font-semibold tracking-wider text-slate-500 uppercase"
                >
                    Conversations récentes
                </h2>
                <Link
                    v-for="item in conversations"
                    :key="item.id"
                    :href="show(item.id)"
                    :aria-current="item.id === current?.id ? 'page' : undefined"
                    class="block truncate rounded-lg px-3 py-2.5 text-sm hover:bg-slate-100 aria-[current=page]:bg-blue-50 aria-[current=page]:font-semibold aria-[current=page]:text-blue-800"
                    @click="menu = false"
                >
                    {{ item.title }}
                </Link>
            </nav>
            <div class="border-t border-slate-200 pt-4">
                <Link
                    :href="editInstructions()"
                    class="mb-3 block font-medium text-blue-700 hover:underline"
                    >Mes instructions</Link
                >
                <Link :href="edit()" class="block truncate font-semibold">{{
                    user.name
                }}</Link>
                <Form v-bind="logout.form()"
                    ><button class="text-sm text-slate-600 hover:underline">
                        Se déconnecter
                    </button></Form
                >
            </div>
        </aside>
        <main class="flex min-w-0 flex-1 flex-col">
            <header
                class="flex items-center gap-3 border-b border-slate-200 bg-white px-5 py-4 md:px-9"
            >
                <button
                    class="md:hidden"
                    aria-label="Ouvrir les conversations"
                    @click="menu = true"
                >
                    <Menu />
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-bold text-blue-950">
                        {{ current?.title ?? 'Assistant' }}
                    </h1>
                    <p class="text-xs text-slate-500">Conversation privée</p>
                </div>
                <p class="ml-auto shrink-0 text-right text-sm text-slate-600">
                    {{ hasMissingCosts ? 'Total partiel' : 'Coût total' }}
                    <strong class="block tabular-nums text-blue-950">{{
                        formatCost(totalCostMicroUsd)
                    }}</strong>
                </p>
            </header>
            <section
                ref="thread"
                aria-label="Messages"
                class="min-h-0 flex-1 overflow-y-auto px-4 py-8"
            >
                <div
                    v-if="!messages.length"
                    class="mx-auto flex h-full max-w-lg flex-col items-center justify-center gap-4 text-center"
                >
                    <Sparkles
                        class="size-12 rounded-2xl bg-blue-100 p-3 text-blue-700"
                    />
                    <h2 class="text-2xl font-bold tracking-tight text-blue-950">
                        Comment puis-je vous aider ?
                    </h2>
                    <p class="text-slate-600">
                        Préparez un entretien, rédigez une relance ou organisez
                        votre recherche de stage ou d’emploi.
                    </p>
                </div>
                <div
                    v-else
                    class="mx-auto max-w-3xl space-y-5 [overflow-wrap:anywhere]"
                >
                    <article
                        v-for="message in messages"
                        :key="message.id"
                        class="w-fit max-w-[94%] rounded-2xl px-5 py-4 shadow-sm"
                        :class="
                            message.role === 'user'
                                ? 'ml-auto bg-blue-700 text-white'
                                : 'bg-white'
                        "
                    >
                        <h2 class="mb-1 text-sm font-bold">
                            {{
                                message.role === 'user'
                                    ? user.name
                                    : 'CareerAssistant'
                            }}
                        </h2>
                        <ChatAnswer
                            v-if="message.role === 'assistant'"
                            :content="message.content"
                            :reasoning="message.reasoning"
                        />
                        <p v-else class="whitespace-pre-wrap">
                            {{ message.content }}
                        </p>
                        <footer
                            v-if="message.role === 'assistant'"
                            class="mt-3 border-t border-slate-100 pt-2 text-xs leading-5 text-slate-600 tabular-nums"
                        >
                            {{ models[message.model] ?? message.model ?? 'Modèle inconnu' }}
                            <template v-if="message.input_tokens != null">
                                · Jetons en entrée : {{ message.input_tokens }}
                            </template>
                            <template v-if="message.output_tokens != null">
                                · Jetons en sortie : {{ message.output_tokens }}
                            </template>
                            · {{ message.cost_micro_usd == null ? 'Coût indisponible' : formatCost(message.cost_micro_usd) }}
                        </footer>
                        <p
                            v-if="
                                message.status === 'failed' &&
                                message.id !== last?.id
                            "
                            class="mt-2 text-sm"
                        >
                            La réponse a été interrompue.
                        </p>
                    </article>
                    <article
                        v-if="active && last?.role === 'user'"
                        class="rounded-2xl bg-white p-5 shadow-sm"
                    >
                        <h2 class="mb-1 text-sm font-bold">CareerAssistant</h2>
                        <ChatAnswer
                            v-if="answer || reasoning"
                            :content="answer"
                            :reasoning="reasoning"
                        />
                        <p v-else role="status" class="animate-pulse">
                            Préparation de la réponse…
                        </p>
                    </article>
                    <p v-if="waiting" role="status" class="text-slate-700">
                        La réponse est en cours de rédaction. Elle s’affichera
                        automatiquement dès qu’elle sera prête.
                    </p>
                    <div
                        v-else-if="
                            !active &&
                            ['rate_limited', 'failed'].includes(last?.status)
                        "
                        class="rounded-xl bg-amber-50 p-4 text-amber-950"
                    >
                        <p
                            v-if="last.model && !models[last.model]"
                            role="alert"
                        >
                            Ce modèle n’est plus disponible. Choisissez un autre
                            modèle et renvoyez votre question.
                        </p>
                        <p v-else-if="last.status === 'failed'" role="alert">
                            La réponse a été interrompue. Votre question est
                            enregistrée. Vous pouvez réessayer ou poser une
                            autre question.
                        </p>
                        <p v-else role="alert">
                            Limite de 5 réponses par minute atteinte. Votre
                            question est enregistrée. Réessayez dans une minute.
                        </p>
                        <button
                            v-if="!last.model || models[last.model]"
                            type="button"
                            class="mt-2 font-semibold underline"
                            @click="requestReply"
                        >
                            Réessayer
                        </button>
                    </div>
                    <p
                        v-else-if="failed && !active"
                        role="alert"
                        class="text-red-700"
                    >
                        Impossible de recevoir la réponse. Rechargez la
                        conversation.
                    </p>
                </div>
            </section>
            <div class="mx-auto w-full max-w-3xl p-4">
                <Form
                    v-bind="store.form(current?.id)"
                    v-slot="{ errors, processing }"
                    :reset-on-success="['content']"
                    class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm focus-within:ring-2 focus-within:ring-blue-500"
                >
                    <label
                        class="mb-3 flex items-center gap-2 text-sm font-medium"
                    >
                        Modèle
                        <select
                            v-model="selectedModel"
                            name="model"
                            required
                            class="min-w-0 rounded-lg border border-slate-300 bg-white px-2 py-1.5"
                        >
                            <option
                                v-for="(label, id) in models"
                                :key="id"
                                :value="id"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>
                    <p
                        v-if="errors.model"
                        role="alert"
                        class="text-sm text-red-700"
                    >
                        {{ errors.model }}
                    </p>
                    <textarea
                        name="content"
                        rows="2"
                        required
                        maxlength="10000"
                        aria-label="Votre message"
                        placeholder="Écrivez votre message…"
                        class="w-full resize-none outline-none"
                        @keydown.enter="submitOnEnter"
                    />
                    <p
                        v-if="errors.content"
                        role="alert"
                        class="text-sm text-red-700"
                    >
                        {{ errors.content }}
                    </p>
                    <button
                        :disabled="processing || active || waiting"
                        class="ml-auto flex items-center gap-2 rounded-xl bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                    >
                        Envoyer <Send :size="16" />
                    </button>
                </Form>
                <p class="mt-3 text-center text-xs text-slate-600">
                    CareerAssistant peut se tromper. Vérifiez les informations
                    importantes.
                </p>
            </div>
        </main>
    </div>
</template>
