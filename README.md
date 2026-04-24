<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Business Radar - Fonctionnement Avec Ou Sans IA

L'application fonctionne sans OpenAI.  
L'IA est un enrichissement optionnel, jamais un point bloquant.

### Mode Sans IA (fallback local)

- L'ingestion RSS continue normalement.
- L'analyse est faite par des règles locales (`FallbackArticleAnalysisService`).
- Le dashboard et les pages détail affichent `fallback_summary`, catégorie, signal, impact et score global.

### Mode Avec IA

- Si `AI_ENABLED=true`, `AI_PROVIDER=openai` et `OPENAI_API_KEY` est configurée, l'application tente une analyse OpenAI.
- Si la requête échoue (401, 429, 5xx, timeout, quota), fallback automatique sans bloquer le traitement.
- La source de l'analyse est stockée dans `article_analysis.analysis_source` (`ai`, `fallback`, `hybrid`).

### Configuration `.env`

```dotenv
OPENAI_API_KEY=
AI_ENABLED=true
AI_PROVIDER=openai
AI_MAX_ARTICLES_PER_RUN=20
AI_MIN_RULE_SCORE=50
AI_MODEL=gpt-4o-mini
```

### Limiter Les Coûts IA

- Désactiver complètement l'IA: `AI_ENABLED=false`
- Limiter le volume par run:
  - `php artisan radar:analyze-articles --limit=20`
- Forcer fallback local:
  - `php artisan radar:analyze-articles --only-fallback`
- Tenter IA en priorité:
  - `php artisan radar:analyze-articles --only-ai --limit=10`
- Réanalyser explicitement:
  - `php artisan radar:analyze-articles --force --limit=5`

### Commandes Utiles

```bash
php artisan migrate
php artisan db:seed --class=SourceSeeder
php artisan radar:fetch-articles
php artisan radar:analyze-articles --limit=20
php artisan test
```

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
