<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    topImpacts: {
        type: Array,
        required: true,
    },
    trending: {
        type: Array,
        required: true,
    },
    feed: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    filterOptions: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const busyIds = ref([]);
const isLoading = ref(false);
const translatingIds = ref([]);
const translationLocales = reactive({});
const translatedTexts = reactive({});
const translationUnavailable = reactive({});

const authUser = computed(() => page.props.auth?.user ?? null);
const isAdmin = computed(() => !!authUser.value?.is_admin);

const form = reactive({
    q: props.filters.q ?? '',
    category: props.filters.category ?? '',
    signal_type: props.filters.signal_type ?? '',
    impact_level: props.filters.impact_level ?? '',
    audience: props.filters.audience ?? '',
    recommended_action: props.filters.recommended_action ?? '',
    source: props.filters.source ?? '',
    period: props.filters.period ?? '',
});

watch(
    () => props.filters,
    (next) => {
        form.q = next.q ?? '';
        form.category = next.category ?? '';
        form.signal_type = next.signal_type ?? '';
        form.impact_level = next.impact_level ?? '';
        form.audience = next.audience ?? '';
        form.recommended_action = next.recommended_action ?? '';
        form.source = next.source ?? '';
        form.period = next.period ?? '';
    },
    { deep: true }
);

const successMessage = computed(() => page.props.flash?.success ?? null);
const errorMessage = computed(() => page.props.flash?.error ?? null);

const dateFormatter = new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const periodLabel = computed(() => {
    const selected = props.filterOptions.periods.find((item) => item.value === form.period);
    return selected ? selected.label : 'toutes periodes';
});

const topImpactCount = computed(() => props.topImpacts.length);
const trendCount = computed(() => props.trending.length);
const feedTotal = computed(() => props.feed?.meta?.total ?? props.feed?.data?.length ?? 0);
const uniqueSources = computed(() => {
    const list = props.feed?.data ?? [];
    return new Set(list.map((item) => item.source).filter(Boolean)).size;
});

const activeFilterChips = computed(() => {
    const chips = [];

    if (form.q) chips.push({ key: 'q', label: `Recherche: ${form.q}` });
    if (form.category) chips.push({ key: 'category', label: `Categorie: ${form.category}` });
    if (form.signal_type) chips.push({ key: 'signal_type', label: `Signal: ${form.signal_type}` });
    if (form.impact_level) chips.push({ key: 'impact_level', label: `Impact: ${form.impact_level}` });
    if (form.audience) chips.push({ key: 'audience', label: `Audience: ${form.audience}` });
    if (form.recommended_action) chips.push({ key: 'recommended_action', label: `Action: ${form.recommended_action}` });

    if (form.source) {
        const source = props.filterOptions.sources.find((item) => item.value === String(form.source));
        chips.push({ key: 'source', label: `Source: ${source?.label ?? form.source}` });
    }

    if (form.period) {
        chips.push({ key: 'period', label: `Periode: ${periodLabel.value}` });
    }

    return chips;
});

function normalizeText(value) {
    if (!value) return '';
    return String(value)
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();
}

function displayDate(article) {
    const rawDate = article.published_at ?? article.fetched_at;
    if (!rawDate) return 'Date inconnue';
    return dateFormatter.format(new Date(rawDate));
}

function impactBadgeClass(level) {
    if (level === 'fort') return 'chip-impact-high';
    if (level === 'moyen') return 'chip-impact-medium';
    return 'chip-impact-low';
}

function signalBadgeClass(signalType) {
    const normalized = normalizeText(signalType);
    if (normalized.includes('menace') || normalized.includes('securite')) {
        return 'chip bg-orange-50 text-orange-700 ring-orange-200';
    }
    if (normalized.includes('opportunite') || normalized.includes('outil')) {
        return 'chip bg-sky-50 text-sky-700 ring-sky-200';
    }
    return 'chip bg-slate-100 text-slate-700 ring-slate-200';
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

function currentArticleLocale(articleId) {
    if (translationLocales[articleId]) {
        return translationLocales[articleId];
    }

    const article = [...props.topImpacts, ...props.trending, ...(props.feed?.data ?? [])]
        .find((item) => item.id === articleId);

    const lang = String(article?.language ?? '').toLowerCase();
    return lang.startsWith('fr') ? 'fr' : 'en';
}

function baseArticleSummary(article) {
    return article.ai_summary || article.fallback_summary || 'Resume en cours de generation.';
}

function articleTitle(article) {
    const locale = currentArticleLocale(article.id);
    return translatedTexts[`${article.id}:${locale}`]?.title || article.title;
}

function articleSummary(article) {
    const locale = currentArticleLocale(article.id);
    return translatedTexts[`${article.id}:${locale}`]?.summary || baseArticleSummary(article);
}

function isTranslating(articleId) {
    return translatingIds.value.includes(articleId);
}

function isTranslationUnavailable(articleId) {
    return !!translationUnavailable[articleId];
}

async function toggleArticleLocale(article, locale) {
    if (!article?.id || !['fr', 'en'].includes(locale)) return;

    translationLocales[article.id] = locale;

    if (translatedTexts[`${article.id}:${locale}`]) {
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
        translatedTexts[`${article.id}:${locale}`] = {
            title: payload.title || article.title,
            summary: payload.summary || baseArticleSummary(article),
        };
        translationUnavailable[article.id] = !payload.translated;
    } catch (error) {
        translationLocales[article.id] = 'fr';
        translationUnavailable[article.id] = true;
        console.error(error);
    } finally {
        translatingIds.value = translatingIds.value.filter((id) => id !== article.id);
    }
}

function scoreClass(score) {
    if (score >= 70) return 'text-rose-600';
    if (score >= 40) return 'text-amber-600';
    return 'text-slate-500';
}

function scoreBadgeClass(score) {
    if (score >= 70) return 'chip-impact-high';
    if (score >= 40) return 'chip-impact-medium';
    return 'chip-neutral';
}

function isBusy(articleId) {
    return busyIds.value.includes(articleId);
}

function toggleSave(article) {
    if (!authUser.value || isBusy(article.id)) return;

    busyIds.value.push(article.id);

    router.post(`/articles/${article.id}/save`, {}, {
        preserveScroll: true,
        onFinish: () => {
            busyIds.value = busyIds.value.filter((id) => id !== article.id);
        },
    });
}

function cleanedFilters() {
    return Object.entries(form).reduce((acc, [key, value]) => {
        if (value !== null && value !== undefined && String(value).trim() !== '') {
            acc[key] = value;
        }
        return acc;
    }, {});
}

function applyFilters() {
    router.get('/dashboard', cleanedFilters(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => {
            isLoading.value = true;
        },
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function resetFilters() {
    form.q = '';
    form.category = '';
    form.signal_type = '';
    form.impact_level = '';
    form.audience = '';
    form.recommended_action = '';
    form.source = '';
    form.period = '';
    applyFilters();
}

function clearFilter(key) {
    form[key] = '';
    applyFilters();
}

function startPageTransition() {
    isLoading.value = true;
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
        <div class="radar-shell">
            <header class="radar-hero">
                <div class="relative z-10 flex flex-col gap-4">
                    <p class="text-xs font-semibold uppercase tracking-[0.22em] text-blue-700">Business Radar</p>
                    <h1 class="font-display text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">
                        Dashboard veille business
                    </h1>
                    <p class="max-w-3xl text-sm text-slate-600 sm:text-base">
                        Lisibilite type newsfeed, priorisation type produit: identifiez les signaux forts en quelques secondes.
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link v-if="authUser" href="/saved" class="btn-primary">Mes favoris</Link>
                        <Link v-if="isAdmin" href="/admin/sources" class="btn-brand">Admin sources</Link>
                        <span v-if="!authUser" class="chip-neutral">Connectez-vous pour sauvegarder</span>
                    </div>
                </div>
            </header>

            <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Top impacts</p>
                    <p class="mt-2 font-display text-2xl font-bold text-slate-900">{{ topImpactCount }}</p>
                </article>
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Tendances 72h</p>
                    <p class="mt-2 font-display text-2xl font-bold text-slate-900">{{ trendCount }}</p>
                </article>
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Articles filtres</p>
                    <p class="mt-2 font-display text-2xl font-bold text-slate-900">{{ feedTotal }}</p>
                </article>
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Sources visibles</p>
                    <p class="mt-2 font-display text-2xl font-bold text-slate-900">{{ uniqueSources }}</p>
                </article>
            </section>

            <div v-if="successMessage" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                {{ successMessage }}
            </div>
            <div v-if="errorMessage" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
                {{ errorMessage }}
            </div>

            <section class="radar-surface p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-display text-xl font-semibold text-slate-900">Filtres</h2>
                    <div class="flex items-center gap-2">
                        <button type="button" class="btn-secondary" @click="resetFilters">Reinitialiser</button>
                        <button type="button" class="btn-primary" :disabled="isLoading" @click="applyFilters">
                            {{ isLoading ? 'Chargement...' : 'Appliquer' }}
                        </button>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <input v-model="form.q" type="text" placeholder="Recherche titre / resume" class="form-field" />

                    <select v-model="form.category" class="form-field">
                        <option value="">Toutes categories</option>
                        <option v-for="category in filterOptions.categories" :key="`category-${category}`" :value="category">{{ category }}</option>
                    </select>

                    <select v-model="form.signal_type" class="form-field">
                        <option value="">Tous signaux</option>
                        <option v-for="signal in filterOptions.signal_types" :key="`signal-${signal}`" :value="signal">{{ signal }}</option>
                    </select>

                    <select v-model="form.impact_level" class="form-field">
                        <option value="">Tous impacts</option>
                        <option v-for="impact in filterOptions.impact_levels" :key="`impact-${impact}`" :value="impact">{{ impact }}</option>
                    </select>

                    <select v-model="form.audience" class="form-field">
                        <option value="">Toutes audiences</option>
                        <option v-for="audience in filterOptions.audiences" :key="`audience-${audience}`" :value="audience">{{ audience }}</option>
                    </select>

                    <select v-model="form.recommended_action" class="form-field">
                        <option value="">Toutes actions</option>
                        <option v-for="action in filterOptions.recommended_actions" :key="`action-${action}`" :value="action">{{ action }}</option>
                    </select>

                    <select v-model="form.source" class="form-field">
                        <option value="">Toutes sources</option>
                        <option v-for="source in filterOptions.sources" :key="`source-${source.value}`" :value="source.value">{{ source.label }}</option>
                    </select>

                    <select v-model="form.period" class="form-field">
                        <option value="">Toutes periodes</option>
                        <option v-for="period in filterOptions.periods" :key="`period-${period.value}`" :value="period.value">{{ period.label }}</option>
                    </select>
                </div>

                <div v-if="activeFilterChips.length" class="mt-4 flex flex-wrap gap-2">
                    <button
                        v-for="chip in activeFilterChips"
                        :key="`chip-${chip.key}`"
                        type="button"
                        class="chip bg-blue-50 text-blue-700 ring-blue-200 transition hover:bg-blue-100"
                        @click="clearFilter(chip.key)"
                    >
                        {{ chip.label }} x
                    </button>
                </div>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="radar-section-title">Top impacts</h2>
                    <p class="radar-muted">Signaux critiques selon vos filtres ({{ periodLabel }})</p>
                </div>

                <div v-if="isLoading" class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <div v-for="s in 4" :key="`top-skeleton-${s}`" class="radar-surface p-5 sm:p-6">
                        <div class="skeleton h-4 w-40" />
                        <div class="mt-3 skeleton h-7 w-11/12" />
                        <div class="mt-2 skeleton h-7 w-9/12" />
                        <div class="mt-5 skeleton h-18 w-full" />
                        <div class="mt-5 skeleton h-10 w-52" />
                    </div>
                </div>

                <div v-else-if="topImpacts.length" class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                    <article
                        v-for="article in topImpacts"
                        :key="`top-${article.id}`"
                        class="radar-surface group flex h-full flex-col gap-4 p-5 transition hover:-translate-y-0.5 hover:shadow-md sm:p-6"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="chip-neutral">{{ article.source ?? 'Source inconnue' }}</span>
                            <span class="chip-category">{{ article.category ?? 'Non classee' }}</span>
                            <span class="chip" :class="impactBadgeClass(article.impact_level)">Impact {{ article.impact_level ?? 'n/a' }}</span>
                            <span class="chip" :class="signalBadgeClass(article.signal_type)">{{ article.signal_type ?? 'Signal inconnu' }}</span>
                            <div class="ml-auto inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5">
                                <button
                                    type="button"
                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                    :class="currentArticleLocale(article.id) === 'fr' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                    @click="toggleArticleLocale(article, 'fr')"
                                >
                                    FR
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                    :class="currentArticleLocale(article.id) === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                    @click="toggleArticleLocale(article, 'en')"
                                >
                                    {{ isTranslating(article.id) ? '...' : 'EN' }}
                                </button>
                            </div>
                            <span v-if="isTranslationUnavailable(article.id)" class="text-xs text-amber-600">Traduction indisponible</span>
                        </div>

                        <h3 class="font-display text-2xl font-semibold leading-tight text-slate-900">
                            <Link :href="`/articles/${article.slug}`" class="transition hover:text-blue-700">
                                {{ articleTitle(article) }}
                            </Link>
                        </h3>

                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                            <span>{{ displayDate(article) }}</span>
                            <span class="chip" :class="scoreBadgeClass(article.global_score ?? 0)">
                                Score global {{ article.global_score ?? 0 }}
                            </span>
                            <span :class="analysisSourceClass(article.analysis_source)">
                                {{ analysisSourceLabel(article.analysis_source) }}
                            </span>
                        </div>

                        <p class="text-sm leading-relaxed text-slate-700">
                            {{ articleSummary(article) }}
                        </p>

                        <div class="rounded-2xl border border-slate-200/90 bg-slate-50/80 px-4 py-3 text-sm text-slate-700">
                            <p class="font-semibold text-slate-900">Pourquoi c'est important</p>
                            <p class="mt-1 leading-relaxed">{{ article.why_it_matters ?? 'Analyse business en cours.' }}</p>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <span v-for="audience in article.audience" :key="`${article.id}-${audience}`" class="chip-audience">
                                {{ audience }}
                            </span>
                            <span v-if="!article.audience?.length" class="chip-neutral">Audience non definie</span>
                        </div>

                        <div class="mt-auto flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-medium text-slate-700">
                                Action: <span class="font-semibold text-blue-700">{{ article.recommended_action ?? 'a lire' }}</span>
                            </p>
                            <div class="flex flex-wrap items-center gap-2">
                                <a :href="article.url" target="_blank" rel="noopener noreferrer" class="btn-primary">Lire l'article</a>
                                <button
                                    type="button"
                                    :disabled="isBusy(article.id) || !authUser"
                                    class="btn-base"
                                    :class="!authUser ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : article.is_saved ? 'btn-success' : 'btn-brand'"
                                    @click="toggleSave(article)"
                                >
                                    {{ !authUser ? 'Connexion requise' : article.is_saved ? 'Sauvegarde' : 'Sauvegarder' }}
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <div v-else class="empty-state">
                    Aucun article a fort impact pour les filtres actifs.
                </div>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="radar-section-title">Tendances recentes</h2>
                    <p class="radar-muted">Signaux detectes sur les dernieres 72 heures</p>
                </div>

                <div v-if="isLoading" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div v-for="s in 6" :key="`trend-skeleton-${s}`" class="radar-surface-soft p-4">
                        <div class="skeleton h-4 w-36" />
                        <div class="mt-3 skeleton h-6 w-10/12" />
                        <div class="mt-2 skeleton h-6 w-8/12" />
                        <div class="mt-4 skeleton h-12 w-full" />
                    </div>
                </div>

                <div v-else-if="trending.length" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <article
                        v-for="article in trending"
                        :key="`trend-${article.id}`"
                        class="radar-surface-soft flex h-full flex-col gap-3 p-4"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="chip-neutral">{{ article.source ?? 'Source inconnue' }}</span>
                            <span class="chip" :class="impactBadgeClass(article.impact_level)">{{ article.impact_level ?? 'n/a' }}</span>
                            <div class="ml-auto inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5">
                                <button
                                    type="button"
                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                    :class="currentArticleLocale(article.id) === 'fr' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                    @click="toggleArticleLocale(article, 'fr')"
                                >
                                    FR
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                    :class="currentArticleLocale(article.id) === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                    @click="toggleArticleLocale(article, 'en')"
                                >
                                    {{ isTranslating(article.id) ? '...' : 'EN' }}
                                </button>
                            </div>
                            <span v-if="isTranslationUnavailable(article.id)" class="text-xs text-amber-600">Traduction indisponible</span>
                        </div>

                        <h3 class="font-display text-lg font-semibold leading-snug text-slate-900">
                            <Link :href="`/articles/${article.slug}`" class="transition hover:text-blue-700">
                                {{ articleTitle(article) }}
                            </Link>
                        </h3>

                        <p class="overflow-hidden text-sm text-slate-600 [display:-webkit-box] [-webkit-box-orient:vertical] [-webkit-line-clamp:3]">
                            {{ articleSummary(article) }}
                        </p>

                        <div class="mt-auto flex items-center justify-between pt-1 text-sm text-slate-500">
                            <span>{{ displayDate(article) }}</span>
                            <span class="font-semibold" :class="scoreClass(article.global_score ?? 0)">{{ article.global_score ?? 0 }}</span>
                        </div>
                    </article>
                </div>

                <div v-else class="empty-state">
                    Pas encore de tendance recente disponible.
                </div>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="radar-section-title">Feed complet</h2>
                    <p class="radar-muted">Liste complete des articles recents, avec filtre et pagination</p>
                </div>

                <div class="radar-surface overflow-hidden">
                    <div v-if="isLoading" class="space-y-3 p-5 sm:p-6">
                        <div v-for="s in 6" :key="`feed-skeleton-${s}`" class="rounded-2xl border border-slate-200/80 p-4">
                            <div class="skeleton h-4 w-40" />
                            <div class="mt-3 skeleton h-6 w-11/12" />
                            <div class="mt-2 skeleton h-6 w-9/12" />
                            <div class="mt-4 skeleton h-11 w-full" />
                        </div>
                    </div>

                    <div v-else-if="feed.data.length" class="divide-y divide-slate-100/90">
                        <article
                            v-for="article in feed.data"
                            :key="`feed-${article.id}`"
                            class="flex flex-col gap-3 px-5 py-5 transition hover:bg-slate-50/80 sm:px-6"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="chip-neutral">{{ article.source ?? 'Source inconnue' }}</span>
                                <span class="chip-category">{{ article.category ?? 'Non classee' }}</span>
                                <span class="chip" :class="impactBadgeClass(article.impact_level)">{{ article.impact_level ?? 'n/a' }}</span>
                                <span class="chip" :class="signalBadgeClass(article.signal_type)">{{ article.signal_type ?? 'Signal inconnu' }}</span>
                                <div class="ml-auto inline-flex items-center rounded-lg border border-slate-200 bg-white p-0.5">
                                    <button
                                        type="button"
                                        class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                        :class="currentArticleLocale(article.id) === 'fr' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                        @click="toggleArticleLocale(article, 'fr')"
                                    >
                                        FR
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                        :class="currentArticleLocale(article.id) === 'en' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'"
                                        @click="toggleArticleLocale(article, 'en')"
                                    >
                                        {{ isTranslating(article.id) ? '...' : 'EN' }}
                                    </button>
                                </div>
                                <span v-if="isTranslationUnavailable(article.id)" class="text-xs text-amber-600">Traduction indisponible</span>
                            </div>

                            <h3 class="font-display text-xl font-semibold leading-tight text-slate-900">
                                <Link :href="`/articles/${article.slug}`" class="transition hover:text-blue-700">
                                    {{ articleTitle(article) }}
                                </Link>
                            </h3>

                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                                <span>{{ displayDate(article) }}</span>
                                <span class="font-semibold" :class="scoreClass(article.global_score ?? 0)">Score global {{ article.global_score ?? 0 }}</span>
                                <span :class="analysisSourceClass(article.analysis_source)">
                                    {{ analysisSourceLabel(article.analysis_source) }}
                                </span>
                                <span class="font-medium text-slate-700">Action: {{ article.recommended_action ?? 'a lire' }}</span>
                            </div>

                            <p class="text-sm leading-relaxed text-slate-700">{{ articleSummary(article) }}</p>

                            <p class="text-sm leading-relaxed text-slate-600">
                                <span class="font-semibold text-slate-800">Pourquoi c'est important:</span>
                                {{ article.why_it_matters ?? 'Analyse business en cours.' }}
                            </p>

                            <div class="flex flex-wrap gap-2">
                                <span v-for="audience in article.audience" :key="`${article.id}-feed-${audience}`" class="chip-audience">
                                    {{ audience }}
                                </span>
                                <span v-if="!article.audience?.length" class="chip-neutral">Audience non definie</span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <a :href="article.url" target="_blank" rel="noopener noreferrer" class="btn-primary">Lire l'article</a>
                                <button
                                    type="button"
                                    :disabled="isBusy(article.id) || !authUser"
                                    class="btn-base"
                                    :class="!authUser ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : article.is_saved ? 'btn-success' : 'btn-brand'"
                                    @click="toggleSave(article)"
                                >
                                    {{ !authUser ? 'Connexion requise' : article.is_saved ? 'Sauvegarde' : 'Sauvegarder' }}
                                </button>
                            </div>
                        </article>
                    </div>

                    <div v-else class="empty-state m-5">
                        Aucun article disponible pour les filtres actifs.
                    </div>
                </div>

                <div v-if="feed.meta?.links?.length" class="radar-surface-soft flex flex-wrap items-center gap-2 p-3 sm:p-4">
                    <template v-for="link in feed.meta.links" :key="`feed-link-${link.label}`">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            class="btn-base min-w-10 px-3"
                            :class="link.active ? 'bg-slate-900 text-white' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'"
                            @click="startPageTransition"
                        >
                            {{ paginationLabel(link.label) }}
                        </Link>
                        <span v-else class="btn-base min-w-10 bg-slate-100 px-3 text-slate-400">
                            {{ paginationLabel(link.label) }}
                        </span>
                    </template>
                </div>
            </section>
        </div>
    </main>
</template>
