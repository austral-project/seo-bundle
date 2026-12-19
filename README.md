# Austral Seo

[![Version](https://img.shields.io/packagist/v/austral/seo-bundle?label=version)](https://packagist.org/packages/austral/seo-bundle)
[![CI](https://github.com/austral-project/seo-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/seo-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/seo-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/seo-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/seo-bundle)](LICENSE)

URLs, redirections, SEO, sitemap, robots.txt and protection of the pages of the Austral entities.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3
- [austral/cache-bundle](https://github.com/austral-project/cache-bundle), [austral/entity-bundle](https://github.com/austral-project/entity-bundle),
  [austral/entity-file-bundle](https://github.com/austral-project/entity-file-bundle) and
  [austral/http-bundle](https://github.com/austral-project/http-bundle) 4.x
- `symfony/rate-limiter`, `symfony/security-csrf` and `symfony/ux-twig-component` (installed with the bundle)

Optional: [austral/admin-bundle](https://github.com/austral-project/admin-bundle) 4 (modules and SEO of the forms),
[austral/domain-bundle](https://github.com/austral-project/domain-bundle) 4 (several domains) and
[austral/elastic-search-bundle](https://github.com/austral-project/elastic-search-bundle) 4 (a document by URL).

## Installation

```bash
composer require austral/seo-bundle
```

If you do not use Symfony Flex, register the bundle in `config/bundles.php`:

```php
return [
    // ...
    Austral\SeoBundle\AustralSeoBundle::class => ['all' => true],
];
```

Then, without Flex:

- create the entities of the application from the skeletons `src/Skeleton/Entity/` (namespace
  `App\Entity\Austral\SeoBundle`): `UrlParameter` (table `austral_seo_url_parameter`), `Redirection`
  (`austral_seo_redirection`), `PasswordList` (`austral_seo_password_list`) and `Password` (`austral_seo_password`);
  replace `##php##` by `<?php`. Other classes are set with the parameters `austral.entity.url_parameter.class`,
  `austral.entity.redirection.class`, `austral.entity.password_list.class` and `austral.entity.password.class`;
- import the routes at the root of the site (no prefix):

  ```yaml
  # config/routes/austral_seo.yaml
  austral_seo:
      resource: '@AustralSeoBundle/config/routes.yaml'
  ```

- update the database schema (`doctrine:migrations:diff`, then `doctrine:migrations:migrate`). To upgrade from 3.1,
  read [UPGRADE-4.0](UPGRADE-4.0.md#database) first.

## Configuration

All the keys, with their default values:

```yaml
# config/packages/austral_seo.yaml
austral_seo:
    # Languages of the site: one URL context by language (with domain-bundle: of a site whose domain has no language).
    # Empty: the default locale of the application (kernel.default_locale).
    languages: []                       # e.g. [fr, en]

    # SEO settings of the contexts (with domain-bundle: when the domains do not set them)
    defaults:
        index: true                     # pages can be indexed by the search engines
        follow: true                    # the search engines can follow the links of the pages
        title_suffix: ~                 # added to the title of every page but the homepage
        title_suffix_homepage: ~        # added to the title of the homepage

    # Routes of the URLs; an entity changes the route of its pages with #[UrlParameterObject(route: ...)]
    routes:
        page: austral_website_page          # route with the parameter "slug" (path of the URL)
        homepage: austral_website_homepage  # route of the URL whose path is empty, without "slug"

    redirection:
        auto: true                      # a redirection is created when the path of a URL changes
        allowed_domains: []             # hosts allowed as destination of an absolute redirection

    protection:
        role: ROLE_SEO_PROTECTED_ACCESS # opens every protected URL (ROLE_ROOT always does)
        session_ttl: 0                  # seconds a password stays valid in the session, 0: the life of the session

    robots:
        rules: []                       # groups of rules of robots.txt, see below
        ai_profile: open                # open, cited or closed

    # Characters advised in the admin (counter of the SEO fields)
    nb_characters:
        ref_title: 70
        ref_description: 150
```

`languages` and `defaults` are read by the default URL context provider (single domain). With domain-bundle, the
domains give the contexts and their settings, and `languages` and `defaults` stay the fallback: `languages` for a site
whose domain has no language, `defaults` for a setting that no domain sets (see [URL contexts](#url-contexts)).

`robots.rules` is a list of groups; `user_agent` takes one value or a list:

```yaml
austral_seo:
    robots:
        rules:
            - { user_agent: '*', allow: ['/'], disallow: ['/search'] }
            - { user_agent: [Googlebot, Bingbot], disallow: ['/private'] }
        ai_profile: cited
```

| `ai_profile` | Robots of the AI |
|--------------|------------------|
| `open` | all allowed (no extra group) |
| `cited` | the robots that train models are refused (`GPTBot`, `ClaudeBot`, `Google-Extended`, `CCBot`...); the robots that search and cite pages are allowed |
| `closed` | the robots that train models and the robots that search and cite pages are refused (`OAI-SearchBot`, `PerplexityBot`, `Claude-SearchBot`...) |

The lists are the constants `RobotsTxtBuilder::AI_TRAINING_ROBOTS` and `RobotsTxtBuilder::AI_SEARCH_ROBOTS`.

The bundle also configures two rate limiters for the password form of the protected URLs, which the application can
change in `framework.rate_limiter`:

```yaml
framework:
    rate_limiter:
        austral_seo_unlock:     { policy: sliding_window, limit: 5, interval: '1 minute' }   # by IP
        austral_seo_unlock_url: { policy: sliding_window, limit: 20, interval: '1 minute' }  # by URL
```

The rule of the uploads of the social images is merged by entity-file-bundle: `social_image`, 10 MB at most, JPEG,
PNG, GIF or WebP.

## Usage

### Entities with a URL

An entity with the attribute `#[UrlParameterObject]` gets one URL (`UrlParameter`) in each URL context it belongs to
(a domain and a language). The URLs are generated only when the entity is saved, never when it is read.

```php
use Austral\EntityBundle\Entity\Entity;
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\TreePageInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;

#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
class Page extends Entity implements UrlParameterAwareInterface, TreePageInterface
{
  use UrlParameterTrait;

  // The URL of the page is "<path of the parent>/<last segment>"
  public function getTreePageParent(?string $domainId = null): ?TreePageInterface
  {
    return $this->parent; // a Page of your entity
  }
}
```

| Option | Default | Effect |
|--------|---------|--------|
| `methodGenerateLastPath` | `__toString()` | Method giving the last segment of the path (slug) of a new URL |
| `methodUrlName` | `__toString()` | Method giving the name of the URL |
| `keyForObjectLink` | short name of the class | Key of the class in the internal links |
| `route` | `austral_seo.routes.page` | Route of the pages of the entity |

- **Path.** The path is `<path of the parent in the same context>/<last segment>` for a `TreePageInterface`
  (`TreePageParentTrait` keeps a parent by domain), the last segment alone otherwise. The last segment is made unique
  in its context with a suffix (`-2`, `-3`...): two URLs of a context never share a path.
- **Parent given by another bundle.** When a `TreePageInterface` has no parent in memory for the domain of a context
  (`getTreePageParent()` returns `null`), the generator dispatches `Austral\SeoBundle\Event\TreePageParentEvent`
  (`TreePageParentEvent::NAME`, `austral.seo.tree_page_parent`) with the object and the context. A listener answers
  with `setParent()`: the parent is checked by `UrlContextProviderInterface::isAllowedParent()` as any other parent
  (`InvalidTreePageParentException` when refused), then kept on the object with `addTreePageParent($parent,
  $domainId)` when it uses `TreePageParentTrait`, so it is not asked again. Without listener or answer, the object
  has no parent; the event makes no query by itself.

```php
use Austral\SeoBundle\Event\TreePageParentEvent;

#[AsEventListener(event: TreePageParentEvent::NAME)]
public function onTreePageParent(TreePageParentEvent $event): void
{
  if ($event->getObject() instanceof Product)
  {
    $event->setParent($this->catalogPage($event->getContext()->domainId));
  }
}
```
- **One URL by domain and by language.** At creation, the last segment is the same in every context; then each URL is
  changed on its own (in the SEO form of its context): a change is not copied to the other domains or languages. A
  translated entity has a URL in the languages of its translations.
- **A path changes.** The URLs under it change too, in the same context, and, with `redirection.auto`, a 301
  redirection is created in this context: `old → new`, the redirections `X → old` become `X → new`, an active
  redirection whose source is the new path is disabled, never `A → A`.
- **Copy.** The copy of an entity gets `<last segment>-copy` (then the suffix of uniqueness), unpublished.
- **Deletion.** The URLs of the entity are deleted (404) and its automatic redirections are disabled.
- **Change of domain.** When the domain of the entity changes in a flush (`domainId` or `domainIds` in its changeset,
  or in the one of its master for a translation: `DoctrineListener::DOMAIN_FIELDS`), its URLs in the contexts it no
  longer has are deleted as for a deletion: the automatic redirections to them are disabled and their path is
  released. No redirection is created: the host changes. The URLs of the contexts it keeps are kept, also those
  without translation in their language. An entity without any context (a disabled site has no context, an unknown
  domain) keeps all its URLs: they come back with its domain. Nothing is deleted on a save without change of domain,
  nor by the command.

`UrlParameterTrait` gives `object.urlParameter` to the templates: an `IndexedUrl` (id, path, name, status, access,
language, domain) read from the index of the URLs without SQL query, `null` when the object has no URL in the
context. Nothing is created when it is read.

```twig
{% if page.urlParameter and page.urlParameter.published %}...{% endif %}
```

### Links: `austral_path` and `austral_url`

```twig
<a href="{{ austral_path(page) }}">{{ page.title }}</a>
<a href="{{ austral_url(page, {page: 2}) }}">...</a>   {# absolute URL, extra parameters of the route #}
```

The target is an entity, a `UrlParameter` or an `IndexedUrl`; the third argument is a `UrlContext` (the current
context by default). The route is never given: it is the route of the entity, or `austral_seo.routes.page` with the
parameter `slug`, `austral_seo.routes.homepage` for an empty path. `_locale` is set to the language of the context
when the route has it. The functions return `""` when the target has no URL in the context. The URL of another
domain is absolute, with the host of its context; the shared router is never changed.

In PHP, the same is done by `Austral\SeoBundle\Routing\UrlGenerator` (public alias `austral.seo.url_generator`):
`path()`, `url()` and `generate()`. The internal links of content-block, email... are resolved by
`Austral\Contracts\Link\LinkResolverInterface`, implemented by `LinkResolver` (class or `keyForObjectLink` of the
entity, or `UrlParameter` with the id of a URL; a URL that is not published has no link).

### Resolving a request

`Austral\SeoBundle\Routing\UrlResolver` (public alias `austral.seo.url_resolver`) finds the URL of a path in a context
(the current one by default): `resolve()` returns the `UrlParameter`, or else the active `Redirection` of this
source, or `null`. The site (website-bundle or the application) resolves the path, then sets the URL on the request
with `setRequestUrlParameter()` (attribute `UrlResolver::REQUEST_ATTRIBUTE`, `_austral_seo_url_parameter`): the SEO
of the page and the protection read it there. It must be set before `kernel.controller` (see
[Security and deployment](#security-and-deployment)).

`resolveObject()` loads the object of a `UrlParameter` or of an `IndexedUrl` (its class and its id): one query, a
translated entity (`TranslateMasterInterface` with a relation `translates`) with all its translations in the same
query, its current language set to the language of the URL. An object already held by Doctrine is returned without
query (only its current language is set). It returns `null` when the class has no `#[UrlParameterObject]` or when the
object does not exist any more.

```php
$url = $urlResolver->resolve($request->getPathInfo());
if ($url instanceof UrlParameterInterface && null !== $object = $urlResolver->resolveObject($url))
{
  $urlResolver->setRequestUrlParameter($request, $url);
}
```

### SEO of the page: `<twig:Austral:SeoHead />`

```twig
<head>
  <twig:Austral:SeoHead />
  {# or for another URL: <twig:Austral:SeoHead urlParameter="{{ urlParameter }}" /> #}
</head>
```

The component renders the `<title>`, the description, the robots, the canonical URL, the `hreflang` alternates and
the Open Graph and Twitter tags of `Austral\SeoBundle\Seo\SeoMetadata` (public alias `austral.seo.metadata`):

- title of the URL (its name otherwise) with the suffix of the context (of the homepage for an empty path);
- robots: index and follow of the context and of the URL; `noindex` for a protected URL;
- canonical: the canonical of the URL made absolute, or the URL of the page;
- `hreflang`: the published and public URLs of the same object in the other languages of its domain, and `x-default`;
- `og:locale` only when the language has the form `language_TERRITORY`.
- `twitter:site`: the `@account` of the X (Twitter) profile of the site (see
  [Social profiles of the site](#social-profiles-of-the-site));
- the JSON-LD of the page, in one `<script type="application/ld+json">` with the CSP nonce of http-bundle
  (`austral_csp_nonce()`), not rendered when the page has no JSON-LD (see [JSON-LD](#json-ld)).

Each value can be replaced in PHP before the rendering (`setTitle()`, `setDescription()`, `setCanonical()`,
`setImage()`). Override the template in `templates/bundles/AustralSeoBundle/components/seo-head/seo-head.html.twig`.

### Social profiles of the site

seo-bundle reads the social profiles of a site (Facebook, LinkedIn, X...) and the name of its organization from the
optional `Austral\SeoBundle\Seo\SocialProfileProviderInterface`. seo-bundle gives no implementation: website-bundle
implements it with its social networks; an application without website-bundle gives its own with an alias of the
interface:

```yaml
# config/services.yaml
services:
    Austral\SeoBundle\Seo\SocialProfileProviderInterface:
        alias: App\Seo\SocialProfileProvider
```

| Method | Returns |
|--------|---------|
| `getSocialProfileUrls(UrlContext $context): array` | The absolute URLs of the profiles of the site of the context, in their order |
| `getOrganizationName(UrlContext $context): ?string` | The name of the organization of the site, `null` when it is not known |

The provider is read by `Austral\SeoBundle\Seo\SocialProfiles`, which receives it as a closure
(`!service_closure '@?...SocialProfileProviderInterface'`): the provider is created only when the profiles are read,
not with `SeoMetadata` on every page. Its methods are called while the `<head>` of the page is rendered: they must not
throw.

- `urls()`: the URLs of the provider that are valid (valid UTF-8 without white space nor control character, scheme
  `http` or `https` whatever its case, with a host), in their order, without duplicates; the others are left out.
- `twitterAccount()`: the `@account` of the first `x.com` or `twitter.com` profile (also `www.` and `mobile.`), written
  in `twitter:site`; a path that is not an account (`home`, `intent`, `share`, `search`...) is ignored.
- `organizationName()`: the name given by the provider, else the title suffix of the context (`title_suffix`, else
  `title_suffix_homepage`) without its separators (`| My site` gives `My site`).

Without provider, there is no `twitter:site` and no `sameAs`.

### JSON-LD

Each page gets at most one JSON-LD script: `{"@context": "https://schema.org", "@graph": [...]}`, built by
`Austral\SeoBundle\JsonLd\JsonLdCollector` from the nodes of every JSON-LD provider. A provider implements
`Austral\SeoBundle\JsonLd\JsonLdProviderInterface`; with autoconfiguration, it is tagged
`austral_seo.json_ld_provider` (priority 0). An application provider for its articles:

```php
namespace App\JsonLd;

use App\Entity\Article;
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\JsonLdProviderInterface;

final class ArticleJsonLdProvider implements JsonLdProviderInterface
{
  public function nodes(JsonLdContext $context): iterable
  {
    $article = $context->getObject();
    if (!$article instanceof Article || null === $context->url)
    {
      return [];
    }

    return [[
      '@type' => 'Article',
      '@id' => $context->url.'#article',
      'headline' => $article->getTitle(),
      'url' => $context->url,
    ]];
  }
}
```

Without autoconfiguration, or to set its priority, tag it:

```yaml
services:
    App\JsonLd\ArticleJsonLdProvider:
        tags:
            - { name: austral_seo.json_ld_provider, priority: 10 }
```

`JsonLdContext` describes the page:

| Member | Content |
|--------|---------|
| `urlContext` | The URL context of the page |
| `urlParameter`, `indexedUrl` | The URL of the page and the same URL in the index of the URLs; `null` for a page without URL |
| `isHomepage` | The page is the homepage of its context (empty path) |
| `url` | The absolute canonical URL of the page |
| `homepageUrl` | The absolute URL of the homepage of the context |
| `getObject()` | The object of the page (`UrlResolver::resolveObject()`), loaded on the first call only: a provider that does not need it costs no query. `null` for a page without object, or when several objects match the URL (logged) |

- A node is an array with a `@type` (a node without `@type` is ignored); its `@context` is removed, the graph gives it.
- When two nodes have the same `@id`, the node of the provider with the highest priority is kept: a provider of the
  application (priority 0) replaces a node of seo-bundle (priority -100).
- The graph is built once by page and request (`kernel.reset`). Without node, no script is rendered.
- A provider must not throw. The nodes of a provider that throws are ignored, and a graph that cannot be encoded is not
  rendered: both are logged, the page is still rendered.
- The graph is encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES |
  JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE` (`JsonLdCollector::JSON_FLAGS`): `<`, `>`, `&`, `'` and `"`
  are written `\u003C`..., so a value cannot close the script.

seo-bundle gives one provider, `JsonLd\Provider\OrganizationJsonLdProvider` (priority -100), on the homepage only:

- `Organization` (`@id` `<homepage URL>#organization`): `name` (`SocialProfiles::organizationName()`), `url` and
  `sameAs` (the social profiles); not given when neither the name nor a profile is known;
- `WebSite` (`@id` `<homepage URL>#website`): `url`, `name`, `inLanguage` (the language of the context, `fr_FR` gives
  `fr-FR`) and `publisher` (the `Organization`).

A provider of the application that gives a node with the same `@id` replaces it. `SeoMetadata::getJsonLdContext()`
gives the context of the current page, `SeoMetadata::getJsonLd()` its encoded graph.

The errors of the JSON-LD are logged on the Monolog channel `austral_seo`: add it to your handlers.

### Sitemap and robots.txt

| Route | Path | Content |
|-------|------|---------|
| `austral_seo_sitemap` | `/sitemap.xml` | The sitemap of the context of the host, or a sitemap index when the host serves several contexts or more than 50 000 URLs |
| `austral_seo_sitemap_context` | `/sitemap-{context}-{page}.xml` | A page of the sitemap of a context (`default_fr`, `domain-<id>_en`...) |
| `austral_seo_robots` | `/robots.txt` | The rules of `austral_seo.robots` and the line `Sitemap` |

The sitemap lists the URLs published, indexed, in the sitemap and not protected (also by a parent), with their last
change (`lastmod`) and their alternates in the other languages (`xhtml:link`). The XML is kept in the pool
`austral_cache.render` of cache-bundle when the cache is enabled, and dropped when a URL is saved. The templates are
overridden in `templates/bundles/AustralSeoBundle/sitemap/`.

Outside of the environment `prod` of the site (`austral_http.env.current`), `/robots.txt` is `Disallow: /` for every
robot.

### Protection of the URLs

A URL is `public` or `protected` (field "access" of its SEO form). A protected URL is opened by:

- a user with the role `austral_seo.protection.role` (`ROLE_SEO_PROTECTED_ACCESS` by default) or `ROLE_ROOT`;
- with password lists attached to the URL: a visitor who gives a valid password of one of these lists. Without list,
  the URL is reserved to the users with the role.

The URLs under a protected URL are protected by the lists of their nearest protected parent. A protected URL is
`noindex`, out of the sitemap and of Elasticsearch, and sent with `Cache-Control: private`. In the admin, the access
and the password lists of a URL are changed only by the users with the role `ROLE_SEO_PROTECTION` (or `ROLE_ROOT`);
the other editors see them read only. See [docs/protection.md](docs/protection.md) for the password form, the session
and the files.

### URL contexts

seo-bundle only knows URL contexts: `Austral\SeoBundle\Context\UrlContext`, a domain (`null` on a single domain) and a
language. They are given by `Austral\SeoBundle\Context\UrlContextProviderInterface`: the current context, the contexts
of the site and of an object, the allowed parent of an object, the host and the scheme of a context, its SEO settings
(`UrlContextSettings`) and its label in the admin.

The default provider, `SingleSiteUrlContextProvider`, serves a single domain: one context by language of
`austral_seo.languages`, the settings of `austral_seo.defaults`, the host and scheme of the request.

For several domains, install [austral/domain-bundle](https://github.com/austral-project/domain-bundle) 4: its bridge
with seo-bundle replaces this provider by `DomainUrlContextProvider` (a context by site and language, the host of each
domain, the settings of the domains). `austral_seo.languages` and `austral_seo.defaults` are still read: for a site
whose domain has no language, and for a setting that no domain sets. See the section "URL contexts (seo-bundle)" of
the README of domain-bundle.

Another provider replaces the default one by overriding the alias of the interface:

```yaml
services:
    Austral\SeoBundle\Context\UrlContextProviderInterface:
        alias: App\Seo\MyUrlContextProvider
```

### Command

```bash
php bin/console austral:seo:generate                     # the URLs of every object, in every context
php bin/console austral:seo:generate --context=default_fr  # in one context (key of the context)
```

Generates the URLs of every entity with `#[UrlParameterObject]` as when they are saved, by batches of 100 objects.
The command never deletes the URLs of a context that an object no longer has: they are deleted when its domain changes.

### Administration (admin-bundle)

When admin-bundle 4 is installed, the bridge `src/Bridge/Admin/` adds the module `seo` (navigation position 520) with:

| Module | Path | Content |
|--------|------|---------|
| `seo/url` | `/austral-admin/seo/url` | The tree of the URLs, a section by context (a flat list when filtered); the form of a URL. No creation, copy or deletion: the URLs follow their objects |
| `seo/seo` | `/austral-admin/seo/seo` | The page "SEO optimization": the titles, descriptions and paths of the URLs in one form (see [SEO optimization page](#seo-optimization-page)) |
| `seo/redirection` | `/austral-admin/seo/redirection` | The redirections of a context, to a path of the site or to an absolute URL of `redirection.allowed_domains` |
| `seo/password-list` | `/austral-admin/seo/password-list` | The password lists of the protected URLs (passwords saved hashed) |

In the modules of the entities with a URL:

- the form gets a fieldset by URL (SEO with the preview of the result of Google and the counter of characters,
  search engines, social networks, protection), the status of the URLs and a button to open each published page;
  the keys of the internal links are shown to the root users. A parent that is not allowed is an error of the form;
- the list gets a column of the status of the URL by context (named "URL status" with a single context, the label of
  the context otherwise), changed from the list when the user has the toggle right of the module of the URLs (read
  only otherwise), a column "URL access" (padlock and context of each protected URL), always shown, and a filter on
  the status of the URLs.

The dashboard shows the number of published URLs and of the other ones. The application changes or disables the
modules in `config/packages/austral_admin.yaml`:

```yaml
austral_admin:
  modules:
    seo:
      children:
        passwordList: { enabled: false }
```

#### SEO optimization page

The page module `seo/seo` (key `optimization` in the configuration, `Bridge\Admin\SeoOptimizationAdmin`), the page
"SEO optimization" of 3.1, changes the SEO of many URLs without opening the form of each object: their titles, their
descriptions and the last segments of their paths. It needs the version of admin-bundle with
`PageAdminEvent::setStatus()` and the variable `save` of `@AustralAdmin/module/form.html.twig`.

- **Three tabs, one form.** The tabs show the same URLs and are saved by one button "Save": "Titles & descriptions"
  (`seoTitle` and `seoDescription`, with the counter of `nb_characters`), "Urls" (`pathLast`, after the path of the
  parent) and "Google results" (the preview of each URL, refreshed while the fields of the other tabs are typed).
  Nothing is lost when the tab changes.
- **Google preview.** Here and in the SEO fieldset of the forms, the preview shows the breadcrumb of Google before the
  last part of the path: `www.site.fr › en › services › contact`, the host of the context of the URL (its domain with
  domain-bundle, the host of the request on a single site) and the parts of its absolute URL (route prefix included).
  It comes from the Twig function `austral_seo_google_breadcrumb(urlParameter)`
  (`Bridge\Admin\Twig\GooglePreviewExtension`); a URL without route keeps the path alone.
- **One context, one group and 100 URLs at a time.** The query parameters `context` (key of the context, buttons only
  when the site has several contexts), `group` (a class of object, buttons with the number of URLs of each class) and
  `page` (100 URLs by page, `SeoOptimizationForm::PER_PAGE`, pagination at the top and at the bottom) choose the URLs
  shown. An unknown value gives the default one: the current context (else the first one), the first group, the first
  page. The groups follow the order of the navigation of the admin (a class without module at the end); a group is
  named by the translation `pages.names.<key>.plural` of its module, else by the name of the module, else by the
  short name of the class.
- **Rows.** Each URL shows its status, its name, a padlock when it is protected (also by a parent), its absolute URL
  and a button "Edit" (new window) to the form of its object: the first module of its class without variants where the
  user can edit (with the language of the URL when it is a language of the content of the admin), else the form of the
  URL in `seo/url` when the user can edit there, else no button.
- **Rights.** The module has `security_key: seo/url`, the roles of the module of the URLs: `ROLE_SEO_URL` opens the
  page; a save needs the right to edit in the module of the URLs (`ROLE_SEO_URL_EDIT`). Without it, or when the module
  of the URLs is disabled, the fields are read only, there is no button "Save" and a POST is refused (403). An
  application that changes the route of the module of the URLs changes `security_key` with it.
- **Save.** Only the URLs sent are loaded (by id, of the context and of the group shown, 100 at most): a URL deleted in
  the meantime, or of another context or class, is ignored. The URLs whose title, description or last segment changed
  are saved in one flush, by the generator as in the form of a URL: the last segment is made unique in the context
  (`-2`, `-3`...), the URLs under it follow, and with `redirection.auto` a 301 redirection is created from the old
  path. The page then redirects to itself (same `context`, `group` and `page`); a form with errors answers 422.
- **`max_input_vars`.** A page of 100 URLs sends three fields by URL. When the values sent reach the PHP limit
  `max_input_vars`, PHP has dropped the values after it (the CSRF token among them): nothing is saved, the page shows
  the message `seoOptimization.flash.tooManyFields` and redirects to itself. Raise `max_input_vars` on the server.

### Elasticsearch (elastic-search-bundle)

When elastic-search-bundle 4 is installed, an object with URLs is indexed once by URL (one document by domain and
language) with the title, the description, the status and the path of the URL. Only the published and public URLs are
indexed; the document of a URL that is deleted, unpublished or protected is deleted, also when only the URL changed.

### Private files (entity-file-bundle)

The voter `Bridge\EntityFile\FileAccessVoter` grants `AUSTRAL_FILE_ACCESS` on a private file from the URL of the
object that shows it:

- a private field of the entity itself: open only when its URL is protected and the visitor opens it, never because
  its URL is public;
- the owners given by `FileOwnerEvent` of entity-file-bundle (the page that carries a block of content-block-bundle,
  for example): open to everyone when the URL is published and public, with the rules of the page when it is
  protected; an owner without URL given as public (a library, a navigation) opens the file to everyone;
- otherwise the voter abstains, and the voter by role of entity-file-bundle decides.

A translation is judged with the URL of its master in its own language, never in another one. A file used by several
owners is open as soon as one of them opens it. See [docs/protection.md](docs/protection.md#files).

## Security and deployment

- **Trusted hosts and proxies.** The absolute URLs of the sitemaps and the line `Sitemap` of robots.txt are built
  with the host of the request, and the sitemaps are cached by host. Set `framework.trusted_hosts`: without it, a
  client can fill the cache pool with invented hosts. Behind a proxy, also set `framework.trusted_proxies`, so that
  the rate limiter by IP of the password form sees the IP of the client.

  ```yaml
  framework:
      trusted_hosts: ['^www\.example\.com$']
      trusted_proxies: '%env(TRUSTED_PROXIES)%'
  ```

- **Request attribute before `kernel.controller`.** The protection is checked on `kernel.controller` for the main
  request whose URL is set in `UrlResolver::REQUEST_ATTRIBUTE` (`_austral_seo_url_parameter`). The site must set it
  (`UrlResolver::setRequestUrlParameter()`) before this event, for example in a `kernel.request` listener after the
  router. Set later, the page is not protected.
- **Rate limiter by URL.** A token of `austral_seo_unlock_url` is consumed only when a password is refused, so that
  valid passwords never lock a page. Its limit is read before the check: parallel requests can pass a few more
  attempts than the limit on a URL. This overrun is bounded by `austral_seo_unlock`, the limiter by IP, consumed on
  every attempt.
- **Internal redirections.** The destination of a redirection is an internal path (with an optional query and
  fragment, `/search?q=shoes`) or an absolute `http`/`https` URL whose host is in `redirection.allowed_domains`.
  `\`, spaces, control characters, `//` at the start, `@` in the authority and other schemes are refused. An internal
  destination is stored without its `/` around the path (`search?q=shoes`): the site that sends the redirection
  (`UrlResolver::resolve()` returns the `Redirection`) builds the `Location` with a `/` before it, never with the
  stored value alone.
- **CSRF and session.** The password form needs a session and `framework.csrf_protection`: without the CSRF token
  manager, every attempt is refused (400).
- **JSON-LD written with `|raw`.** The template of `Austral:SeoHead` escapes every value but one: the JSON-LD is
  written with `|raw` in its `<script type="application/ld+json">`. This exception is justified: `JsonLdCollector`
  encodes the graph with the `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS` and `JSON_HEX_QUOT` flags, so `<`, `>`,
  `&`, `'` and `"` are written `\u003C`... and no value can close the script or add markup; escaping it with Twig would
  break the JSON. An override of the template must write `metadata.jsonLd` as it is, never inside another string, and
  keep `nonce="{{ austral_csp_nonce() }}"`.

## Documentation

- [Protection of the URLs](docs/protection.md)

The full documentation is available at https://austral.dev.

## Versions

| Bundle | Symfony | PHP | Branch |
|--------|---------|-----|---------|
| 4.x    | 7.4     | ≥ 8.4 | `4.x` |
| 3.1    | 5.4 / 6.4 | ≥ 8.0 | `3.1` (maintenance) |

See the [CHANGELOG](CHANGELOG.md) and, to upgrade from 3.1, [UPGRADE-4.0](UPGRADE-4.0.md).

## Contributing

Contributions are welcome: see the [contributing guide](https://github.com/austral-project/.github/blob/master/CONTRIBUTING.md). To report a security issue, follow the [security policy](https://github.com/austral-project/.github/blob/master/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).

## Credits

Created by [Matthieu Beurel](https://www.mbeurel.com). Sponsored by [Yipikai Studio](https://yipikai.studio).
