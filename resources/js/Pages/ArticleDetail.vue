<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    article: {
        type: Object,
        required: true,
    },
    similarArticles: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const isSaving = ref(false);
const translatingIds = ref([]);
const locales = reactive({});
const translations = reactive({});
const translationUnavailable = reactive({});
const authUser = computed(() => page.props.auth?.user ?? null);

const successMessage = computed(() => page.props.flash?.success ?? null);
const errorMessage = computed(() => page.props.flash?.error ?? null);

const dateFormatter = new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

function displayDate(rawDate) {
    if (!rawDate) {
        return 'Date inconnue';
    }
    return dateFormatter.format(new Date(rawDate));
}

function impactBadgeClass(level) {
    if (level === 'fort') return 'chip-impact-high';
    if (level === 'moyen') return 'chip-impact-medium';
    return 'chip-impact-low';
}

function scoreClass(score) {
    if (score >= 70) return 'text-rose-600';
    if (score >= 40) return 'text-amber-600';
    return 'text-slate-500';
}

function analysisSourceLabel(source) {
    if (source === 'ai') return 'Analyse IA';
    if (source === 'hybrid') return 'Hybride';
    return 'Analyse automatique';
}

function analysisSourceClass(source) {
    if (source === 'ai') return 'chip bg-blue-50 text-blue-700 ring-blue-200';
    if (source === 'hybrid') return 'chip bg-violet-50 text-violet-700 ring-violet-200';
    return 'chip bg-slate-100 text-slate-700 ring-slate-200';
}

function baseSummary(article) {
    return article.ai_summary || article.fallback_summary || 'Resume indisponible.';
}

function currentLocale(articleId) {
    if (locales[articleId]) {
        return locales[articleId];
    }

    const allArticles = [props.article, ...(props.similarArticles ?? [])];
    const article = allArticles.find((item) => item?.id === articleId);
    const lang = String(article?.language ?? '').toLowerCase();

    return lang.startsWith('fr') ? 'fr' : 'en';
}

function articleTitle(article) {
    const locale = currentLocale(article.id);
    return translations[`${article.id}:${locale}`]?.title || article.title;
}

function articleSummary(article) {
    const locale = currentLocale(article.id);
    return translations[`${article.id}:${locale}`]?.summary || baseSummary(article);
}

function isTranslating(articleId) {
    return translatingIds.value.includes(articleId);
}

function isTranslationUnavailable(articleId) {
    return !!translationUnavailable[articleId];
}

async function toggleLocale(article, locale) {
    if (!article?.id || !['fr', 'en'].includes(locale)) return;

    locales[article.id] = locale;

    if (translations[`${article.id}:${locale}`]) {
        return;
    }

    if (isTranslating(article.id)) {
        return;
    }

    translatingIds.value.push(article.id);

    try {
        const response = await fetch(`/articles/${article.id}/translation?target_locale=${locale}`, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
            },
        });

        if (!response.ok) {
            throw new Error(`Translation request failed with status ${response.status}`);
        }

        const payload = await response.json();
        translations[`${article.id}:${locale}`] = {
            title: payload.title || article.title,
            summary: payload.summary || baseSummary(article),
        };
        translationUnavailable[article.id] = !payload.translated;
    } catch (error) {
        locales[article.id] = 'fr';
        translationUnavailable[article.id] = true;
        console.error(error);
    } finally {
        translatingIds.value = translatingIds.value.filter((id) => id !== article.id);
    }
}

function toggleSave() {
    if (!authUser.value || isSaving.value) return;
    isSaving.value = true;

    router.post(`/articles/${props.article.id}/save`, {}, {
        preserveScroll: true,
        onFinish: () => {
            isSaving.value = false;
        },
    });
}
</script>

<template>
    <main class="min-h-screen px-4 py-6 sm:px-8 sm:py-10">
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <Link href="/dashboard" class="btn-secondary">Retour dashboard</Link>
                    <Link v-if="authUser" href="/saved" class="btn-primary">Mes favoris</Link>
                </div>
                <p class="text-xs text-slate-500">
                    Business Radar est un agregateur. Le contenu integral reste chez l'editeur source.
                </p>
            </div>

            <div v-if="successMessage" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ successMessage }}
            </div>
            <div v-if="errorMessage" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
                {{ errorMessage }}
            </div>

            <article class="radar-hero">
                <div class="relative z-10">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="chip-neutral">{{ article.source?.name ?? 'Source inconnue' }}</span>
                        <span class="chip-category">{{ article.category ?? 'non classee' }}</span>
                        <span class="chip-signal">{{ article.signal_type ?? 'signal en cours' }}</span>
                        <span class="chip" :class="impactBadgeClass(article.impact_level)">{{ article.impact_level ?? 'impact n/a' }}</span>
                        <div class="ml-auto inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5">
                            <button
                                type="button"
                                class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                :class="currentLocale(article.id) === 'fr' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                @click="toggleLocale(article, 'fr')"
                            >
                                FR
                            </button>
                            <button
                                type="button"
                                class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                :class="currentLocale(article.id) === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                @click="toggleLocale(article, 'en')"
                            >
                                {{ isTranslating(article.id) ? '...' : 'EN' }}
                            </button>
                        </div>
                        <span v-if="isTranslationUnavailable(article.id)" class="text-xs text-amber-600">Traduction indisponible</span>
                    </div>

                    <h1 class="mt-4 font-display text-3xl font-bold leading-tight text-slate-900 sm:text-4xl lg:text-5xl">
                        {{ articleTitle(article) }}
                    </h1>

                    <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                        <span>Publie le {{ displayDate(article.published_at ?? article.fetched_at) }}</span>
                        <span class="font-semibold" :class="scoreClass(article.impact_score ?? 0)">
                            Score impact {{ article.impact_score ?? 0 }}
                        </span>
                        <span class="font-semibold" :class="scoreClass(article.global_score ?? 0)">
                            Score global {{ article.global_score ?? 0 }}
                        </span>
                        <span :class="analysisSourceClass(article.analysis_source)">
                            {{ analysisSourceLabel(article.analysis_source) }}
                        </span>
                        <span>Action: {{ article.recommended_action ?? 'a lire' }}</span>
                    </div>

                    <div class="mt-6 flex flex-wrap items-center gap-2">
                        <a :href="article.url" target="_blank" rel="noopener noreferrer" class="btn-primary">
                            Lire l'article original
                        </a>
                        <button
                            type="button"
                            :disabled="isSaving || !authUser"
                            class="btn-base"
                            :class="!authUser ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : article.is_saved ? 'btn-success' : 'btn-brand'"
                            @click="toggleSave"
                        >
                            {{ !authUser ? 'Connexion requise' : article.is_saved ? 'Retirer des favoris' : 'Sauvegarder' }}
                        </button>
                    </div>
                </div>
            </article>

            <section class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article class="radar-surface p-5 sm:p-6">
                    <h2 class="font-display text-xl font-semibold text-slate-900">Resume IA</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-700">
                        {{ articleSummary(article) }}
                    </p>
                </article>

                <article class="radar-surface p-5 sm:p-6">
                    <h2 class="font-display text-xl font-semibold text-slate-900">Pourquoi c'est important</h2>
                    <p class="mt-3 text-sm leading-relaxed text-slate-700">
                        {{ article.why_it_matters ?? 'Contexte business indisponible.' }}
                    </p>
                </article>
            </section>

            <section class="radar-surface p-5 sm:p-6">
                <h2 class="font-display text-xl font-semibold text-slate-900">Fiche d'analyse</h2>

                <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <dt class="text-slate-500">Categorie</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ article.category ?? 'non classee' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <dt class="text-slate-500">Type de signal</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ article.signal_type ?? 'n/a' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <dt class="text-slate-500">Niveau d'impact</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ article.impact_level ?? 'n/a' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <dt class="text-slate-500">Score d'impact</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ article.impact_score ?? 0 }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm sm:col-span-2">
                        <dt class="text-slate-500">Action recommandee</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ article.recommended_action ?? 'a lire' }}</dd>
                    </div>
                </dl>

                <div class="mt-4">
                    <p class="text-sm font-semibold text-slate-800">Audience ciblee</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <span v-for="audience in article.audience" :key="`audience-${audience}`" class="chip-audience">
                            {{ audience }}
                        </span>
                        <span v-if="!article.audience?.length" class="chip-neutral">Audience non definie</span>
                    </div>
                </div>
            </section>

            <section v-if="article.raw_excerpt" class="radar-surface p-5 sm:p-6">
                <h2 class="font-display text-xl font-semibold text-slate-900">Extrait source (sanitise)</h2>
                <p class="mt-2 text-xs text-slate-500">
                    Extrait partiel uniquement. Le contenu complet reste sur le site original.
                </p>
                <p class="mt-3 whitespace-pre-wrap text-sm leading-relaxed text-slate-700">
                    {{ article.raw_excerpt }}
                </p>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="radar-section-title">Articles similaires</h2>
                    <p class="radar-muted">Correspondance par categorie et type de signal</p>
                </div>

                <div v-if="similarArticles.length" class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <article v-for="similar in similarArticles" :key="`similar-${similar.id}`" class="radar-surface-soft p-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="chip-neutral">{{ similar.source ?? 'Source inconnue' }}</span>
                            <span class="chip" :class="impactBadgeClass(similar.impact_level)">{{ similar.impact_level ?? 'n/a' }}</span>
                            <div class="ml-auto inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5">
                                <button
                                    type="button"
                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                    :class="currentLocale(similar.id) === 'fr' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                    @click="toggleLocale(similar, 'fr')"
                                >
                                    FR
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                    :class="currentLocale(similar.id) === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                    @click="toggleLocale(similar, 'en')"
                                >
                                    {{ isTranslating(similar.id) ? '...' : 'EN' }}
                                </button>
                            </div>
                            <span v-if="isTranslationUnavailable(similar.id)" class="text-xs text-amber-600">Traduction indisponible</span>
                        </div>

                        <h3 class="mt-3 font-display text-lg font-semibold leading-snug text-slate-900">
                            <Link :href="`/articles/${similar.slug}`" class="transition hover:text-blue-700">
                                {{ articleTitle(similar) }}
                            </Link>
                        </h3>

                        <p class="mt-2 text-sm text-slate-600">
                            {{ articleSummary(similar) }}
                        </p>

                        <div class="mt-3 flex items-center justify-between text-sm text-slate-500">
                            <span>{{ displayDate(similar.published_at ?? similar.fetched_at) }}</span>
                            <span class="font-semibold" :class="scoreClass(similar.impact_score ?? 0)">
                                {{ similar.impact_score ?? 0 }}
                            </span>
                        </div>
                    </article>
                </div>

                <div v-else class="empty-state">
                    Aucun article similaire pour cette combinaison categorie/signal.
                </div>
            </section>
        </div>
    </main>
</template>
