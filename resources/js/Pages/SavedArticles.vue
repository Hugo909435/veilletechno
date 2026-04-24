<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    saved: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const noteForm = reactive({});
const savingNoteIds = ref([]);
const removingIds = ref([]);

const successMessage = computed(() => page.props.flash?.success ?? null);
const errorMessage = computed(() => page.props.flash?.error ?? null);

const dateFormatter = new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

function displayDate(article) {
    const rawDate = article?.published_at ?? article?.fetched_at;
    if (!rawDate) return 'Date inconnue';
    return dateFormatter.format(new Date(rawDate));
}

function impactBadgeClass(level) {
    if (level === 'fort') return 'chip-impact-high';
    if (level === 'moyen') return 'chip-impact-medium';
    return 'chip-impact-low';
}

function getNote(savedItem) {
    if (Object.prototype.hasOwnProperty.call(noteForm, savedItem.id)) {
        return noteForm[savedItem.id];
    }
    return savedItem.note ?? '';
}

function updateNote(savedItem) {
    if (savingNoteIds.value.includes(savedItem.id)) return;
    savingNoteIds.value.push(savedItem.id);

    router.patch(`/saved/${savedItem.id}`, {
        note: getNote(savedItem),
    }, {
        preserveScroll: true,
        onFinish: () => {
            savingNoteIds.value = savingNoteIds.value.filter((id) => id !== savedItem.id);
        },
    });
}

function removeFavorite(savedItem) {
    if (removingIds.value.includes(savedItem.id)) return;
    removingIds.value.push(savedItem.id);

    router.delete(`/saved/${savedItem.id}`, {
        preserveScroll: true,
        onFinish: () => {
            removingIds.value = removingIds.value.filter((id) => id !== savedItem.id);
        },
    });
}

function paginationLabel(label) {
    return String(label ?? '')
        .replace(/<[^>]*>/g, '')
        .replace(/&laquo;|&#171;/gi, '<')
        .replace(/&raquo;|&#187;/gi, '>')
        .replace(/&amp;/gi, '&')
        .trim();
}
</script>

<template>
    <main class="min-h-screen px-4 py-6 sm:px-8 sm:py-10">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            <header class="radar-hero">
                <div class="relative z-10 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-700">Business Radar</p>
                        <h1 class="mt-2 font-display text-3xl font-bold tracking-tight text-slate-900">Mes favoris</h1>
                        <p class="mt-2 text-sm text-slate-600">
                            Un espace personnel pour centraliser vos signaux importants et vos notes d'action.
                        </p>
                    </div>
                    <Link href="/dashboard" class="btn-primary">Retour dashboard</Link>
                </div>
            </header>

            <div v-if="successMessage" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ successMessage }}
            </div>
            <div v-if="errorMessage" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
                {{ errorMessage }}
            </div>

            <section class="space-y-4">
                <div v-if="saved.data.length" class="space-y-4">
                    <article
                        v-for="savedItem in saved.data"
                        :key="`saved-${savedItem.id}`"
                        class="radar-surface p-5 sm:p-6"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="chip-neutral">{{ savedItem.article.source ?? 'Source inconnue' }}</span>
                            <span class="chip-category">{{ savedItem.article.category ?? 'Non classee' }}</span>
                            <span class="chip-signal">{{ savedItem.article.signal_type ?? 'Signal inconnu' }}</span>
                            <span class="chip" :class="impactBadgeClass(savedItem.article.impact_level)">{{ savedItem.article.impact_level ?? 'n/a' }}</span>
                        </div>

                        <h2 class="mt-3 font-display text-2xl font-semibold leading-tight text-slate-900">
                            <Link :href="`/articles/${savedItem.article.slug}`" class="transition hover:text-blue-700">
                                {{ savedItem.article.title }}
                            </Link>
                        </h2>

                        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                            <span>{{ displayDate(savedItem.article) }}</span>
                            <span class="font-semibold text-slate-700">Impact: {{ savedItem.article.impact_score ?? 0 }}</span>
                            <span class="font-semibold text-slate-700">Global: {{ savedItem.article.global_score ?? 0 }}</span>
                            <span class="chip-neutral">{{ savedItem.article.analysis_source ?? 'fallback' }}</span>
                            <span>Action: {{ savedItem.article.recommended_action ?? 'a lire' }}</span>
                        </div>

                        <p class="mt-3 text-sm leading-relaxed text-slate-700">
                            {{ savedItem.article.ai_summary ?? savedItem.article.fallback_summary ?? 'Resume indisponible.' }}
                        </p>

                        <div class="mt-4 rounded-2xl border border-slate-200/90 bg-slate-50/80 p-3">
                            <label class="text-sm font-semibold text-slate-800" :for="`note-${savedItem.id}`">
                                Note personnelle
                            </label>
                            <textarea
                                :id="`note-${savedItem.id}`"
                                v-model="noteForm[savedItem.id]"
                                rows="3"
                                class="form-field mt-2"
                                :placeholder="savedItem.note ? '' : 'Ajouter une note operationnelle...'"
                            />
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-2">
                            <button type="button" :disabled="savingNoteIds.includes(savedItem.id)" class="btn-brand" @click="updateNote(savedItem)">
                                {{ savingNoteIds.includes(savedItem.id) ? 'Enregistrement...' : 'Enregistrer la note' }}
                            </button>
                            <button type="button" :disabled="removingIds.includes(savedItem.id)" class="btn-danger" @click="removeFavorite(savedItem)">
                                {{ removingIds.includes(savedItem.id) ? 'Retrait...' : 'Retirer des favoris' }}
                            </button>
                            <a :href="savedItem.article.url" target="_blank" rel="noopener noreferrer" class="btn-primary">
                                Lire l'article original
                            </a>
                        </div>
                    </article>
                </div>

                <div v-else class="empty-state">
                    Vous n'avez pas encore de favoris. Sauvegardez vos signaux depuis le dashboard.
                </div>
            </section>

            <div v-if="saved.meta?.links?.length" class="radar-surface-soft flex flex-wrap items-center gap-2 p-3 sm:p-4">
                <template v-for="link in saved.meta.links" :key="`saved-link-${link.label}`">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="btn-base min-w-10 px-3"
                        :class="link.active ? 'bg-slate-900 text-white' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'"
                    >
                        {{ paginationLabel(link.label) }}
                    </Link>
                    <span v-else class="btn-base min-w-10 bg-slate-100 px-3 text-slate-400">
                        {{ paginationLabel(link.label) }}
                    </span>
                </template>
            </div>
        </div>
    </main>
</template>
