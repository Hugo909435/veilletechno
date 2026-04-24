<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    sources: {
        type: Array,
        required: true,
    },
    aiStatus: {
        type: Object,
        required: true,
    },
    articles: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const editingSourceId = ref(null);
const editForms = reactive({});
const pendingAction = ref(null);
const pendingSourceId = ref(null);

const createForm = reactive({
    name: '',
    url: '',
    feed_url: '',
    type: 'rss',
    category_hint: '',
    reliability_score: 5,
    is_active: true,
});

const successMessage = computed(() => page.props.flash?.success ?? null);
const errorMessage = computed(() => page.props.flash?.error ?? null);

const dateFormatter = new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const activeSourcesCount = computed(() => props.sources.filter((source) => source.is_active).length);
const errorSourcesCount = computed(() => props.sources.filter((source) => source.last_error).length);
const aiErrorCount = computed(() => props.aiStatus.latest_errors?.length ?? 0);

function formatDate(rawDate) {
    if (!rawDate) return 'Jamais';
    return dateFormatter.format(new Date(rawDate));
}

function analysisBadgeClass(source) {
    if (source === 'ai') return 'chip bg-blue-50 text-blue-700 ring-blue-200';
    if (source === 'hybrid') return 'chip bg-violet-50 text-violet-700 ring-violet-200';
    return 'chip bg-slate-100 text-slate-700 ring-slate-200';
}

function analysisLabel(source) {
    if (source === 'ai') return 'Analyse IA';
    if (source === 'hybrid') return 'Hybride';
    return 'Fallback';
}

function isPending(action, sourceId = null) {
    return pendingAction.value === action && pendingSourceId.value === sourceId;
}

function withPending(action, sourceId, callback) {
    pendingAction.value = action;
    pendingSourceId.value = sourceId;

    callback(() => {
        pendingAction.value = null;
        pendingSourceId.value = null;
    });
}

function normalizePayload(form) {
    return {
        name: form.name,
        url: form.url,
        feed_url: form.feed_url,
        type: 'rss',
        category_hint: form.category_hint || null,
        reliability_score: Number(form.reliability_score ?? 0),
        is_active: !!form.is_active,
    };
}

function resetCreateForm() {
    createForm.name = '';
    createForm.url = '';
    createForm.feed_url = '';
    createForm.type = 'rss';
    createForm.category_hint = '';
    createForm.reliability_score = 5;
    createForm.is_active = true;
}

function createSource() {
    withPending('create', null, (finish) => {
        router.post('/admin/sources', normalizePayload(createForm), {
            preserveScroll: true,
            onSuccess: () => {
                resetCreateForm();
            },
            onFinish: finish,
        });
    });
}

function startEdit(source) {
    editingSourceId.value = source.id;
    editForms[source.id] = {
        name: source.name,
        url: source.url,
        feed_url: source.feed_url,
        category_hint: source.category_hint ?? '',
        reliability_score: source.reliability_score ?? 5,
        is_active: !!source.is_active,
    };
}

function cancelEdit() {
    editingSourceId.value = null;
}

function updateSource(sourceId) {
    const form = editForms[sourceId];
    if (!form) return;

    withPending('update', sourceId, (finish) => {
        router.patch(`/admin/sources/${sourceId}`, normalizePayload(form), {
            preserveScroll: true,
            onSuccess: () => {
                editingSourceId.value = null;
            },
            onFinish: finish,
        });
    });
}

function toggleSource(source) {
    withPending('toggle', source.id, (finish) => {
        router.patch(`/admin/sources/${source.id}/toggle`, {}, {
            preserveScroll: true,
            onFinish: finish,
        });
    });
}

function testSource(source) {
    withPending('test', source.id, (finish) => {
        router.post(`/admin/sources/${source.id}/test`, {}, {
            preserveScroll: true,
            onFinish: finish,
        });
    });
}

function deleteSource(source) {
    if (!window.confirm(`Supprimer la source "${source.name}" ?`)) return;

    withPending('delete', source.id, (finish) => {
        router.delete(`/admin/sources/${source.id}`, {
            preserveScroll: true,
            onFinish: finish,
        });
    });
}
</script>

<template>
    <main class="min-h-screen px-4 py-6 sm:px-8 sm:py-10">
        <div class="radar-shell">
            <header class="radar-hero">
                <div class="relative z-10 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-blue-700">Business Radar Admin</p>
                        <h1 class="mt-2 font-display text-3xl font-bold tracking-tight text-slate-900">Gestion des sources RSS</h1>
                        <p class="mt-2 text-sm text-slate-600">Pilotez la qualite du pipeline d'ingestion depuis une seule interface.</p>
                    </div>
                    <Link href="/dashboard" class="btn-primary">Retour dashboard</Link>
                </div>
            </header>

            <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Sources</p>
                    <p class="mt-2 font-display text-2xl font-bold text-slate-900">{{ sources.length }}</p>
                </article>
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Actives</p>
                    <p class="mt-2 font-display text-2xl font-bold text-emerald-700">{{ activeSourcesCount }}</p>
                </article>
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">En erreur</p>
                    <p class="mt-2 font-display text-2xl font-bold text-rose-700">{{ errorSourcesCount }}</p>
                </article>
                <article class="stat-kpi">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Type</p>
                    <p class="mt-2 font-display text-2xl font-bold text-slate-900">RSS</p>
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
                    <h2 class="font-display text-xl font-semibold text-slate-900">Etat IA</h2>
                    <span class="chip-neutral">Erreurs recentes: {{ aiErrorCount }}</span>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">IA activee</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ aiStatus.enabled ? 'Oui' : 'Non' }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Cle OpenAI</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ aiStatus.openai_key_configured ? 'Configuree' : 'Absente' }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Modele</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ aiStatus.model }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Provider</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ aiStatus.provider }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Analyses IA</p>
                        <p class="mt-1 font-semibold text-blue-700">{{ aiStatus.ai_count ?? 0 }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Fallback</p>
                        <p class="mt-1 font-semibold text-slate-900">{{ aiStatus.fallback_count ?? 0 }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Hybride</p>
                        <p class="mt-1 font-semibold text-violet-700">{{ aiStatus.hybrid_count ?? 0 }}</p>
                    </article>
                    <article class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 text-sm">
                        <p class="text-slate-500">Dernieres erreurs IA</p>
                        <p class="mt-1 font-semibold text-rose-700">{{ aiErrorCount }}</p>
                    </article>
                </div>

                <div v-if="aiStatus.latest_errors?.length" class="mt-4 space-y-2">
                    <div
                        v-for="errorItem in aiStatus.latest_errors"
                        :key="`ai-error-${errorItem.id}`"
                        class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <Link
                                v-if="errorItem.article_slug"
                                class="font-semibold text-rose-900 underline"
                                :href="`/articles/${errorItem.article_slug}`"
                            >
                                {{ errorItem.article_title ?? `Article #${errorItem.article_id}` }}
                            </Link>
                            <span v-else class="font-semibold text-rose-900">{{ errorItem.article_title ?? `Article #${errorItem.article_id}` }}</span>
                            <span class="text-xs text-rose-700">{{ formatDate(errorItem.analyzed_at) }}</span>
                        </div>
                        <p class="mt-1 whitespace-pre-wrap break-words">{{ errorItem.ai_error }}</p>
                    </div>
                </div>
            </section>

            <section class="radar-surface p-5 sm:p-6">
                <h2 class="font-display text-xl font-semibold text-slate-900">Ajouter une source</h2>
                <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <input v-model="createForm.name" type="text" placeholder="Nom" class="form-field" />
                    <input v-model="createForm.category_hint" type="text" placeholder="Categorie hint (optionnel)" class="form-field" />
                    <input v-model="createForm.url" type="url" placeholder="URL site (https://...)" class="form-field" />
                    <input v-model="createForm.feed_url" type="url" placeholder="URL flux RSS (https://...)" class="form-field" />
                    <input v-model.number="createForm.reliability_score" type="number" min="0" max="10" class="form-field" />
                    <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
                        <input v-model="createForm.is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-blue-600" />
                        Source active
                    </label>
                </div>
                <div class="mt-4">
                    <button type="button" :disabled="isPending('create', null)" class="btn-brand" @click="createSource">
                        {{ isPending('create', null) ? 'Creation...' : 'Creer la source' }}
                    </button>
                </div>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="radar-section-title">Sources existantes</h2>
                    <p class="radar-muted">{{ sources.length }} source(s)</p>
                </div>

                <div v-if="sources.length" class="space-y-3">
                    <article v-for="source in sources" :key="`source-${source.id}`" class="radar-surface p-4 sm:p-5">
                        <div v-if="editingSourceId === source.id" class="space-y-3">
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                <input v-model="editForms[source.id].name" type="text" class="form-field" />
                                <input v-model="editForms[source.id].category_hint" type="text" class="form-field" />
                                <input v-model="editForms[source.id].url" type="url" class="form-field" />
                                <input v-model="editForms[source.id].feed_url" type="url" class="form-field" />
                                <input v-model.number="editForms[source.id].reliability_score" type="number" min="0" max="10" class="form-field" />
                                <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700">
                                    <input v-model="editForms[source.id].is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-blue-600" />
                                    Source active
                                </label>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" :disabled="isPending('update', source.id)" class="btn-brand" @click="updateSource(source.id)">
                                    {{ isPending('update', source.id) ? 'Mise a jour...' : 'Enregistrer' }}
                                </button>
                                <button type="button" class="btn-secondary" @click="cancelEdit">Annuler</button>
                            </div>
                        </div>

                        <div v-else class="space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="chip-neutral">#{{ source.id }}</span>
                                <span class="chip" :class="source.is_active ? 'bg-emerald-100 text-emerald-700 ring-emerald-200' : 'bg-slate-100 text-slate-700 ring-slate-200'">
                                    {{ source.is_active ? 'Active' : 'Inactive' }}
                                </span>
                                <span class="chip-audience">Score {{ source.reliability_score }}</span>
                                <span v-if="source.category_hint" class="chip-category">{{ source.category_hint }}</span>
                            </div>

                            <h3 class="font-display text-xl font-semibold text-slate-900">{{ source.name }}</h3>

                            <div class="space-y-1 text-sm text-slate-600">
                                <p><span class="font-semibold text-slate-800">Site:</span> {{ source.url }}</p>
                                <p><span class="font-semibold text-slate-800">Flux:</span> {{ source.feed_url }}</p>
                                <p><span class="font-semibold text-slate-800">Dernier test/fetch:</span> {{ formatDate(source.last_fetched_at) }}</p>
                            </div>

                            <div v-if="source.last_error" class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
                                <p class="font-semibold">Derniere erreur</p>
                                <p class="mt-1 whitespace-pre-wrap break-words">{{ source.last_error }}</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" class="btn-secondary" @click="startEdit(source)">Modifier</button>
                                <button type="button" :disabled="isPending('toggle', source.id)" class="btn-warning" @click="toggleSource(source)">
                                    {{ isPending('toggle', source.id) ? 'Mise a jour...' : source.is_active ? 'Desactiver' : 'Activer' }}
                                </button>
                                <button type="button" :disabled="isPending('test', source.id)" class="btn-brand" @click="testSource(source)">
                                    {{ isPending('test', source.id) ? 'Test en cours...' : 'Tester le flux' }}
                                </button>
                                <button type="button" :disabled="isPending('delete', source.id)" class="btn-danger" @click="deleteSource(source)">
                                    {{ isPending('delete', source.id) ? 'Suppression...' : 'Supprimer' }}
                                </button>
                            </div>
                        </div>
                    </article>
                </div>

                <div v-else class="empty-state">
                    Aucune source configuree.
                </div>
            </section>

            <section class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <h2 class="radar-section-title">Articles analyses</h2>
                    <p class="radar-muted">{{ articles.length }} article(s)</p>
                </div>

                <div class="radar-surface overflow-hidden">
                    <div v-if="articles.length" class="divide-y divide-slate-100/90">
                        <article
                            v-for="article in articles"
                            :key="`admin-article-${article.id}`"
                            class="space-y-2 px-5 py-4 sm:px-6"
                        >
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="chip-neutral">#{{ article.id }}</span>
                                <span :class="analysisBadgeClass(article.analysis_source)">{{ analysisLabel(article.analysis_source) }}</span>
                                <span class="chip-audience">Score {{ article.global_score ?? 0 }}</span>
                                <span v-if="article.impact_level" class="chip-impact-medium">{{ article.impact_level }}</span>
                                <span v-if="article.category" class="chip-category">{{ article.category }}</span>
                                <span v-if="article.signal_type" class="chip-signal">{{ article.signal_type }}</span>
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <Link :href="`/articles/${article.slug}`" class="font-semibold text-slate-900 underline">
                                    {{ article.title }}
                                </Link>
                                <span class="text-xs text-slate-500">{{ formatDate(article.analyzed_at) }}</span>
                            </div>

                            <p class="text-sm text-slate-600">Source: {{ article.source ?? 'N/A' }}</p>

                            <div v-if="article.ai_error" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
                                {{ article.ai_error }}
                            </div>
                        </article>
                    </div>

                    <div v-else class="empty-state m-5">
                        Aucun article analysé pour le moment.
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>
