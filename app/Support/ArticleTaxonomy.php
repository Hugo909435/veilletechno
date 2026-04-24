<?php

namespace App\Support;

final class ArticleTaxonomy
{
    public const CATEGORIES = [
        'IA',
        'SEO / GEO / Search',
        'E-commerce',
        'SaaS / Startups',
        'Développement',
        'Cybersécurité',
        'Paiement / Fintech',
        'Marketing digital',
        'Réglementation',
        'Infrastructure / Cloud',
        'Outils / Productivité',
    ];

    public const SIGNAL_TYPES = [
        'opportunité',
        'menace',
        'tendance',
        'outil',
        'réglementation',
        'sécurité',
        'mise à jour produit',
    ];

    public const IMPACT_LEVELS = [
        'faible',
        'moyen',
        'fort',
    ];

    public const AUDIENCES = [
        'freelance',
        'e-commerce',
        'SaaS',
        'agence',
        'développeur',
        'startup',
    ];

    public const RECOMMENDED_ACTIONS = [
        'à lire',
        'à surveiller',
        'à tester',
        'à appliquer vite',
        'à anticiper',
    ];

    public const PRIORITY_CATEGORIES = [
        'IA',
        'SEO / GEO / Search',
        'E-commerce',
        'Cybersécurité',
        'Paiement / Fintech',
    ];

    public const STRATEGIC_KEYWORDS = [
        'google',
        'openai',
        'ai overview',
        'seo',
        'geo',
        'shopify',
        'stripe',
        'cve',
        'breach',
        'aws',
        'meta ads',
    ];
}
