<script setup>
import { Form, Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { chat } from '@/routes';
import { update } from '@/routes/instructions';

const props = defineProps({ instructions: String });
const text = ref(props.instructions ?? '');
const count = computed(() => Array.from(text.value).length);
const tooLong = computed(() => count.value > 500);
</script>

<template>
    <main class="min-h-dvh bg-slate-100 px-5 py-10 text-slate-900">
        <Head title="Mes instructions" />
        <div class="mx-auto max-w-xl">
            <Link
                :href="chat()"
                class="font-medium text-blue-700 hover:underline"
                >← Retour au chat</Link
            >
            <section
                class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
            >
                <h1 class="text-2xl font-bold text-blue-950">
                    Mes instructions
                </h1>
                <p class="mt-2 text-sm text-slate-600">
                    Ces préférences s’appliquent dès votre prochaine question
                    dans toutes vos conversations. Videz le champ et enregistrez
                    pour les effacer.
                </p>
                <Form
                    v-bind="update.form()"
                    v-slot="{ errors, processing, recentlySuccessful, isDirty }"
                    class="mt-6"
                >
                    <label for="instructions" class="font-medium"
                        >Comment souhaitez-vous que je vous réponde ?</label
                    >
                    <textarea
                        id="instructions"
                        v-model="text"
                        name="instructions"
                        rows="6"
                        aria-describedby="limit error"
                        :aria-invalid="tooLong || !!errors.instructions"
                        placeholder="Par exemple, répondez en deux puces."
                        class="mt-2 block w-full rounded-xl border border-slate-300 p-3 focus:outline-blue-700"
                    />
                    <p
                        id="limit"
                        class="mt-1 text-right text-sm text-slate-600"
                    >
                        {{ count }} / 500 caractères
                    </p>
                    <p id="error" role="alert" class="text-sm text-red-700">
                        {{
                            tooLong
                                ? 'Limitez vos instructions à 500 caractères.'
                                : errors.instructions
                        }}
                    </p>
                    <button
                        :disabled="processing || tooLong"
                        class="mt-4 rounded-xl bg-blue-700 px-5 py-3 font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                    >
                        Enregistrer
                    </button>
                    <p
                        v-if="recentlySuccessful && !isDirty"
                        role="status"
                        class="mt-3 text-sm text-green-800"
                    >
                        Instructions enregistrées.
                    </p>
                </Form>
            </section>
        </div>
    </main>
</template>
