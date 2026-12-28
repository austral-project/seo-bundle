# Austral Seo

[![Version](https://img.shields.io/packagist/v/austral/seo-bundle?label=version)](https://packagist.org/packages/austral/seo-bundle)
[![CI](https://github.com/austral-project/seo-bundle/actions/workflows/ci.yml/badge.svg?branch=4.x)](https://github.com/austral-project/seo-bundle/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/austral/seo-bundle/php?version=4.x-dev)](https://packagist.org/packages/austral/seo-bundle)
[![Symfony](https://img.shields.io/badge/symfony-7.4-black)](https://symfony.com/releases/7.4)
[![License](https://img.shields.io/github/license/austral-project/seo-bundle)](LICENSE)

URLs, redirections, SEO, structured data (JSON-LD), sitemap, robots.txt and protection of the pages of the Austral
entities.

> This bundle is part of [Austral](https://github.com/austral-project), a modular back office and CMS for Symfony.

## Requirements

- PHP 8.4 or higher
- Symfony 7.4
- Doctrine ORM 3
- [austral/cache-bundle](https://github.com/austral-project/cache-bundle), [austral/entity-bundle](https://github.com/austral-project/entity-bundle),
  [austral/entity-file-bundle](https://github.com/austral-project/entity-file-bundle),
  [austral/entity-translate-bundle](https://github.com/austral-project/entity-translate-bundle) and
  [austral/http-bundle](https://github.com/austral-project/http-bundle) 4.x
- `symfony/event-dispatcher`, `symfony/property-access`, `symfony/rate-limiter`, `symfony/security-csrf` and
  `symfony/ux-twig-component` (installed with the bundle)

Optional: [austral/admin-bundle](https://github.com/austral-project/admin-bundle) 4 (modules and SEO of the forms),
[austral/domain-bundle](https://github.com/austral-project/domain-bundle) 4 (several domains) and
[austral/elastic-search-bundle](https://github.com/austral-project/elastic-search-bundle) 4 (a document by URL).

## Installation

```bash
composer require austral/seo-bundle
```

With Symfony Flex, the recipe registers the bundle and `AustralEntityTranslateBundle`, and creates the entities of the
application and the configuration. If you do not use Symfony Flex, register the bundle and the ones it needs in
`config/bundles.php`:

```php
return [
    // ...
    Austral\ToolsBundle\AustralToolsBundle::class => ['all' => true],
    Austral\EntityBundle\AustralEntityBundle::class => ['all' => true],
    Austral\EntityFileBundle\AustralEntityFileBundle::class => ['all' => true],
    Austral\EntityTranslateBundle\AustralEntityTranslateBundle::class => ['all' => true],
    Austral\HttpBundle\AustralHttpBundle::class => ['all' => true],
    Austral\CacheBundle\AustralCacheBundle::class => ['all' => true],
    Symfony\UX\TwigComponent\TwigComponentBundle::class => ['all' => true],
    Austral\SeoBundle\AustralSeoBundle::class => ['all' => true],
];
```

Then, without Flex:

- create the entities of the application from the skeletons `src/Skeleton/Entity/` (namespace
  `App\Entity\Austral\SeoBundle`): `UrlParameter` (table `austral_seo_url_parameter`), `Redirection`
  (`austral_seo_redirection`), `PasswordList` (`austral_seo_password_list`), `Password` (`austral_seo_password`),
  `JsonLdMapping` (`austral_seo_json_ld_mapping`), `JsonLdMappingTranslate`
  (`austral_seo_json_ld_mapping_translate`) and `JsonLdMappingObject` (`austral_seo_json_ld_mapping_object`); replace
  `##php##` by `<?php`. Other classes are set with the parameters `austral.entity.url_parameter.class`,
  `austral.entity.redirection.class`, `austral.entity.password_list.class`, `austral.entity.password.class`,
  `austral.entity.json_ld_mapping.class`, `austral.entity.json_ld_mapping_translate.class` and
  `austral.entity.json_ld_mapping_object.class`;
- import the routes at the root of the site (no prefix):

  ```yaml
  # config/routes/austral_seo.yaml
  austral_seo:
      resource: '@AustralSeoBundle/config/routes.yaml'
  ```

- without website-bundle, set `austral_seo.routes` to the routes of your pages (see [Configuration](#configuration));
- update the database schema (`doctrine:migrations:diff`, then `doctrine:migrations:migrate`). To upgrade from 3.1,
  read [UPGRADE-4.0](UPGRADE-4.0.md#database) first.

With or without Flex, delete `public/robots.txt` and `public/sitemap.xml`: the web server would send them instead of
the ones of the bundle.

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

    # Types of the catalog of the structured data, all enabled; false disables a type by its key
    json_ld:
        types: {}                       # e.g. { faq_page: false }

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
- **Published at once.** A new URL is published as soon as its entity is saved. To create it as a draft, change the
  status of the URLs given by `UrlParameterGenerator::prepare($object)`, and persist them with the entity before the
  flush; `prepare()` can be called again after it. The copy of an entity is unpublished.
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
source, or `null`. Two things to know:

- it returns the URL whatever its status: check `isPublished()`, or the drafts are open to everyone;
- a URL, also a draft, is found before a redirection of the same path. A redirection to its own path is ignored.

The site (website-bundle or the application) resolves the path, then sets the URL on the request
with `setRequestUrlParameter()` (attribute `UrlResolver::REQUEST_ATTRIBUTE`, `_austral_seo_url_parameter`): the SEO
of the page and the protection read it there. It must be set before `kernel.controller` (see
[Security and deployment](#security-and-deployment)).

`resolveObject()` loads the object of a `UrlParameter` or of an `IndexedUrl` (its class and its id): one query, a
translated entity (`TranslateMasterInterface` with a relation `translates`) with all its translations in the same
query, its current language set to the language of the URL. An object already held by Doctrine is returned without
query (only its current language is set). It returns `null` when the class has no `#[UrlParameterObject]` or when the
object does not exist any more.

In a listener of `kernel.request`, after the router:

```php
// Parameter "slug" of the route of the pages: the path of a URL never has the prefix of the route (/{_locale}/{slug})
$resolved = $urlResolver->resolve((string) $request->attributes->get('slug', ''));
if ($resolved instanceof RedirectionInterface)
{
  $event->setResponse($this->redirect($resolved)); // see "Redirections"

  return;
}
$object = $resolved instanceof UrlParameterInterface && $resolved->isPublished() ? $urlResolver->resolveObject($resolved) : null;
if (null === $object)
{
  throw new NotFoundHttpException();
}
$urlResolver->setRequestUrlParameter($request, $resolved);
```

### Redirections

With `redirection.auto`, a redirection is created when the path of a URL changes. The other ones are created in the
module `seo/redirection`, or in PHP:

```php
$redirection = (new Redirection())
  ->setLanguage('en')
  ->setUrlSource('christmas')
  ->setUrlDestination('desserts?season=winter')
  ->setStatusCode(302)
  ->setIsActive(true);
```

- A redirection created in PHP is inactive by default, and its language is required.
- The status codes are 301 (default), 302 and 410 (gone, without destination).
- The form of the module refuses a destination that is empty (but for a 410) or that is the source of the redirection.
  The entity does not check it.
- The source and the destination have no prefix of route. When the routes of the site have one (`/{_locale}/{slug}`),
  send an automatic redirection to the URL of its `UrlParameter` (`$urlGenerator->path($redirection->getUrlParameter())`),
  and write the prefix in the destination of a manual one (`en/desserts`). `UrlResolver` sends nothing itself.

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
- `hreflang`: the published and public URLs of the same object in the other languages of its domain, and `x-default`; a
  language with a territory is written `fr-FR`;
- `og:locale` only when the language has the form `language_TERRITORY`.
- `twitter:site`: the `@account` of the X (Twitter) profile of the site (see
  [Social profiles of the site](#social-profiles-of-the-site));
- the JSON-LD of the page, in one `<script type="application/ld+json">` with the CSP nonce of http-bundle
  (`austral_csp_nonce()`), not rendered when the page has no JSON-LD or is protected (see [JSON-LD](#json-ld)).

Each value can be replaced in PHP before the rendering (`setTitle()`, `setDescription()`, `setCanonical()`,
`setImage()`). Override the template in `templates/bundles/AustralSeoBundle/components/seo-head/seo-head.html.twig`.

### Social profiles of the site

`Austral\SeoBundle\Seo\SocialProfiles` reads the social profiles of a site (Facebook, LinkedIn, X...) and the name of
its organization from the variables of the site: `site.sameAs` and `site.name` (see
[Variables of the site](#variables-of-the-site)). website-bundle gives the profiles from its social networks; an
application without website-bundle gives them with its own `SiteVariableProviderInterface`. The providers are created
only when the profiles are read, not with `SeoMetadata` on every page.

- `urls()`: the URLs of `site.sameAs` that are valid (valid UTF-8 without white space nor control character, scheme
  `http` or `https` whatever its case, with a host), in their order, without duplicates; the others are left out.
- `twitterAccount()`: the `@account` of the first `x.com` or `twitter.com` profile (also `www.` and `mobile.`), written
  in `twitter:site`; a path that is not an account (`home`, `intent`, `share`, `search`...) is ignored.
- `organizationName()`: the value of `site.name`, `null` when it is empty.

Without profile, there is no `twitter:site`.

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
  application (priority 0) replaces a node of the structured data set in the admin (priority -100).
- A protected page (its URL is protected, or a URL above it) has no JSON-LD at all: no provider is called. The form of
  its password is rendered without data of the page.
- The graph is built once by page and request (`kernel.reset`). Without node, no script is rendered.
- A provider must not throw. The nodes of a provider that throws are ignored, and a graph that cannot be encoded is not
  rendered: both are logged, the page is still rendered.
- The graph is encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES |
  JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE` (`JsonLdCollector::JSON_FLAGS`): `<`, `>`, `&`, `'` and `"`
  are written `\u003C`..., so a value cannot close the script.

seo-bundle gives one provider, `JsonLd\Provider\MappedJsonLdProvider` (priority -100): the structured data set in the
admin and the defaults of the entities (see [Structured data (JSON-LD)](#structured-data-json-ld)). The `Organization`
and the `WebSite` of the site are set there too. A provider of the application that gives a node with the same `@id`
replaces it. `SeoMetadata::getJsonLdContext()` gives the context of the current page, `SeoMetadata::getJsonLd()` its
encoded graph.

The errors of the JSON-LD are logged on the Monolog channel `austral_seo`: add it to your handlers.

### Structured data (JSON-LD)

The JSON-LD of the pages is set in the admin, without code: a type of schema.org from a catalog, for the whole site, a
type of page (all its pages or some of them) or a URL, with the source of each property. The developer can give a
default on the entity (`#[JsonLd]`).
The nodes are given by `MappedJsonLdProvider` (see [JSON-LD](#json-ld)).

#### Catalog

Each type of the catalog declares its properties, typed (text, URL, image, date, number, boolean, person,
organization, list of URLs, list of texts, list of images, list of nodes) and required or not. The types are in three
groups:

| Group | Types (key) |
|-------|-------------|
| Google rich results | `article` (`Article`, `NewsArticle`, `BlogPosting`), `breadcrumb_list`, `item_list` (carousel), `course`, `dataset`, `discussion_forum_posting`, `quiz` (education Q&A), `employer_aggregate_rating`, `event`, `image_object`, `job_posting`, `local_business` (and sub-types), `math_solver`, `movie`, `organization`, `product`, `profile_page`, `qa_page`, `recipe`, `review`, `aggregate_rating`, `software_application`, `vacation_rental`, `video_object` |
| Base types | `website`, `web_page` (`WebPage`, `AboutPage`, `ContactPage`, `CollectionPage`, `SearchResultsPage`), `person`, `service`, `place`, `offer`, `brand` |
| Read by Bing and the AI engines, not shown by Google | `faq_page`, `how_to`, `claim_review`, `book` |

Speakable and paywalled content are properties of `WebPage` and `Article`. `breadcrumb_list` is automatic: built from
the tree of the URLs, without query.

Every type is enabled. A type is disabled by its key:

```yaml
# config/packages/austral_seo.yaml
austral_seo:
    json_ld:
        types:
            faq_page: false
```

A disabled type disappears from the admin. Its mappings stay in the database, but they are ignored on the pages.

A bundle or the application adds a type: a service that extends `JsonLd\Catalog\AbstractJsonLdType`, with the tag
`austral_seo.json_ld_type`. It is disabled by its key in the same way.

```yaml
services:
    App\JsonLd\EventJsonLdType:
        tags:
            - { name: austral_seo.json_ld_type }
```

#### The module "Structured data"

The module `seo/json-ld` (see [Administration](#administration-admin-bundle)) is the only place where the structured
data are set. A row is:

- a target (`JsonLdMappingInterface::getTarget()`, enum `Enum\JsonLdMappingTarget`, column `target`):
  - **the whole site** (`Site`): every page of the site, the pages without object included (see
    [Pages without object](#pages-without-object));
  - a **type of page** (`ObjectClass`, the default of a new row): a class with `#[UrlParameterObject]`, then the
    **pages chosen** of this class (a multiple select, several pages possible). No page chosen: every page of the type.
    Pages chosen: only these pages, in all their languages and URLs (one `Organization` on the homepage in every
    language). A row has one class only;
  - a **URL** (`Url`): one page in one language. Choose the type of page and the page, save, then choose one of the
    URLs of this page. A URL of another page is refused. A row whose URL is not chosen yet applies to no page;
- a domain (with domain-bundle and several domains, for the whole site and a type of page only): every domain by
  default, or one domain. A URL has the domain of its context;
- a type of the catalog and its sub-type. The types that fit the type of page come first;
- the source of each property:
  - **variable**: a variable of the page, of the object or of the site, only of a type that the property accepts
    (dates for `datePublished`, images for `image`);
  - **text**: a fixed text, translated by language, with variables (`%page.title% - %site.name%`). The other types of
    property (URL, date, number) take a fixed value, the same in every language;
  - **automatic**: built by the bundle (`breadcrumb_list`, `item_list`);
  - **empty**: not written (not offered for a required property);
  - a property left on its default keeps the default of the type (`headline` = `%page.title%`).

For example, on a site with news:

| Target | Type | Pages concerned |
|--------|------|-----------------|
| The whole site | `organization`, `website` | every page, the homepage included |
| Type of page `News`, no page chosen | `article` | every news |
| Type of page `News`, pages chosen "Video A" and "Video B" | `video_object` | these two news, in every language |
| URL `fr` of the news "Video A" | `video_object`, with another `name` | the French URL of "Video A" only |

**A row is created in two steps.** The creation sets the target, the type of page (type of page, URL), the page (URL),
the domain (whole site, type of page) and the type of the catalog; save, then set the rest. Once the row is created,
its target, its type of page, its page (URL) and its type of the catalog are fixed: they are shown read only, and a
value sent for them is ignored. For another target, type of page, page or type, create a new row. After the creation:

| Target | Can be changed |
|--------|----------------|
| The whole site | the domain, the sub-type, the values, enabled |
| Type of page | the pages chosen (add, remove, none: every page of the type), the domain, the sub-type, the values, enabled |
| URL | the URL (one of the URLs of its page), the sub-type, the values, enabled |

**Duplicates.** A row is refused (422) when another row has the same type of the catalog, the same domain and the same
target (the whole site, every page of the type, or the URL), also when the other row is disabled. A page is chosen in
one row only for a type of the catalog, a class and a domain: the message names the pages already chosen elsewhere. A
row of a domain and a row of every domain can choose the same page: the row of the domain replaces the other one. A
row in duplicate cannot be enabled from the list.

**Duplicate.** "Duplicate" copies a row, disabled, with its target, its type of page, its pages chosen and its page;
the message tells what to change before enabling it (its domain, its pages or its URL). It is not proposed, and
refused (400), for a row of the whole site or of every page of a type on a site with a single domain.

The form of a row shows a preview of the JSON-LD on a real page (the URL of the row, else the first published page of
its target, the homepage first for the whole site), the required properties without value, the number of pages
concerned and of pages with a required property without value, and a link to the test of the rich results of Google.

The list shows the target of each row ("The whole site", the type of page and its pages chosen, "URL to choose" for a
URL not chosen yet) and the number of pages concerned: pages, not URLs (a page in two languages counts once); the
pages without object are not counted. The list is filtered by page: the rows that apply to this page, in every domain
(the whole site, every page of its type, the pages chosen that include it, its URLs), without the defaults
`#[JsonLd]`. "Add" in a list filtered on a page opens the form with its type of page and this page chosen (parameter
`object`, `<class>#<id>`); an object without URL (unknown, deleted) is ignored. The form of an object with a URL has a
fieldset "Structured data" (column on the right): the number of types enabled for this page (enabled on at least one of
its URLs, each URL in its domain, after the order below), and a button to the list filtered on it. Nothing else is set
in the form of the object.

#### Order of the mappings

For a page, at most one node by type (never two `Article`), in this order:

1. the attributes `#[JsonLd]` of the class of its object;
2. the row of the whole site: the row of the domain of the page, else the row of every domain. It replaces the
   attribute of the same type, in every class;
3. the row of every page of its type (domain, else every domain). It replaces the row of the whole site of the same
   type;
4. the row of its type whose pages chosen include the page (domain, else every domain): its properties replace the
   ones of the same type, a new type is added;
5. the row of the URL of the page, in the same way.

The most precise row wins: a disabled row removes its type, an enabled row of pages chosen or of a URL enables again a
type disabled above. Types of different keys are added.

A text has no fallback: a text missing in the language of the page leaves the property empty.

A default `#[JsonLd]` replaced by an enabled row of the whole site, or of every page of its class for one domain, is
shown in the list as "replaced by" with the target and the domain of this row.

#### Pages without object

The rows of the whole site also apply to the pages without an Austral object that render `<twig:Austral:SeoHead />`
(a page of search, a controller of the application). Only the variables `%page.…%` and `%site.…%` exist there. A
protected page has no JSON-LD, with or without object.


#### Defaults of the developer: `#[JsonLd]`

An entity declares its structured data by default, one attribute by type:

```php
use Austral\SeoBundle\Attribute\JsonLd;
use Austral\SeoBundle\Attribute\UrlParameterObject;

#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle')]
#[JsonLd('Article', ['headline' => '%object.title%', 'image' => '%object.image%'])]
#[JsonLd('FAQPage', [
  'mainEntity' => '%object.questions%',
  'mainEntity.name' => '%item.question%',
  'mainEntity.acceptedAnswer.text' => '%item.answer%',
])]
class News extends Entity implements UrlParameterAwareInterface
{
}
```

- `type`: the key of the type (`article`), its schema.org type (`Article`) or a sub-type (`NewsArticle`);
- `values`: a template by property, `<list>.<sub-property>` for the sub-properties of a list; the other properties
  keep the default of the type;
- `enabled: false` removes a type given by a parent class.

The same rules as the module apply (closed list of variables, types disabled in the configuration). An unknown type,
property or variable is logged (warning) and ignored; the rest of the attribute is used.

The list of the module shows these defaults with the rows, with the badge "Defined in the code". "Customize" (POST with the
CSRF token, right `create` of the module) copies a default as a row of every page of its type of page for every
domain, its texts in the current language, then opens its form. A row of the module replaces the attribute.

#### Variables

A variable is written `%group.path%`, in a text or alone:

| Group | Variables |
|-------|-----------|
| Page | `%page.url%` (absolute canonical URL), `%page.title%` (SEO title, else the name of the URL), `%page.description%`, `%page.name%`, `%page.language%` (`fr-FR`), `%page.homepageUrl%`, `%page.image%` (social image) |
| Object | the fields of the object of the page and of its direct relations: `%object.title%`, `%object.author.name%`, the files of entity-file as absolute URLs. Rows of a type of page or of a URL only |
| Site | `%site.name%`, `%site.url%`, `%site.logo%`, `%site.sameAs%` and the variables of the providers (see [Variables of the site](#variables-of-the-site)) |
| Item | in the sub-properties of a list: the fields of an object of the list, `%item.question%` |

- The replacement is simple: no Twig, no expression. `%%` writes a `%`; another `%` is kept (`50% off`).
- The list is closed: only the variables of the type of page are read, with PropertyAccess on their path. An unknown
  variable is refused when the row is saved ("Unknown variable: %object.titre%").
- A row of the whole site has the variables `%page.…%` and `%site.…%` only: a `%object.…%` is refused when it is
  saved. A value that comes from a row of the whole site is always read without object, also when a more precise row
  replaces other properties of the same type: a `%object.…%` written in such a row outside of the form gives nothing.
- An empty variable gives an empty string in a text; a property whose whole value is empty is not written (the
  preview shows it when it is required).
- HTML is removed from the texts, and the white spaces are reduced (a description written in an editor).
- An object with a URL that is not published and public in the context of the page gives no value (relation) and is
  left out of a collection. A collection gives 100 objects at most (`ListSource::MAX_LIMIT`).

The variables of the object are found in the Doctrine metadata of its class: fields of text, date, number and boolean,
the fields of its translation, the files of entity-file (a private file is never a variable), the same fields of its
relations to one object (one level), and its collections (source of a list). Left out by default: the identifiers,
the fields whose name looks secret (`password`, `token`...), the personal data (`email`, `username`, `phone`, IP
address) and the relations to a user account.

`Austral\SeoBundle\Event\JsonLdVariablesEvent` (`austral.seo.json_ld_variables`), dispatched once by class and group,
adds, adds back or removes a variable:

```php
use Austral\SeoBundle\Event\JsonLdVariablesEvent;
use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;

#[AsEventListener(event: JsonLdVariablesEvent::NAME)]
public function onJsonLdVariables(JsonLdVariablesEvent $event): void
{
  if (Shop::class === $event->getClass() && VariableGroup::Object === $event->getGroup())
  {
    // the telephone of a shop is published on purpose
    $event->add(new Variable(
      'object.telephone', VariableType::Text, VariableGroup::Object, 'fields.telephone.entitled', path: 'telephone',
    ));
    $event->remove('object.internalNote');
  }
}
```

The name of a variable starts with its group (`object.` or `item.`); the label is a translation key of the domain
`austral`.

#### Variables of the site

The variables `%site.…%` come from the services that implement
`Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface`, by context (the name and the logo of the domain on a
site with several domains). For a variable, the provider with the highest priority that gives a value wins; an empty
value (`null`, `""`, `[]`, white spaces) leaves it to the next one.

| Provider | Priority | Variables |
|----------|----------|-----------|
| domain-bundle | 10 | `site.name`, `site.logo`, `site.email`, `site.telephone`, `site.address` |
| website-bundle | 0 | `site.sameAs` (social networks), `site.name` |
| seo-bundle | -100 | `site.name` (title suffix without its separators), `site.url` (URL of the homepage) |

A provider of the application:

```php
namespace App\Seo;

use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\JsonLd\Variable\SiteVariableProviderInterface;
use Austral\SeoBundle\JsonLd\Variable\SiteVariables;
use Austral\SeoBundle\JsonLd\Variable\Variable;
use Austral\SeoBundle\JsonLd\Variable\VariableGroup;
use Austral\SeoBundle\JsonLd\Variable\VariableType;

final class SiteVariableProvider implements SiteVariableProviderInterface
{
  public function getSiteVariables(): array
  {
    // site.name, site.url, site.logo and site.sameAs are known by every site
    return [new Variable('site.vatId', VariableType::Text, VariableGroup::Site, 'json_ld.variables.site.vatId')];
  }

  public function getSiteValues(UrlContext $context): array
  {
    return [
      SiteVariables::SAME_AS => ['https://www.linkedin.com/company/acme'],
      'site.vatId' => 'FR00123456789',
    ];
  }
}
```

```yaml
# config/services.yaml
services:
    App\Seo\SiteVariableProvider:
        tags:
            - { name: austral_seo.site_variable_provider, priority: 20 }
```

The values of a context are read once by request. The methods are called while the `<head>` is rendered: they must
not throw (a provider that throws is logged and ignored).

#### Lists of objects (`ItemList`)

A page that lists objects ("News") gets a `CollectionPage` and an `ItemList` (type `item_list`): one item by object,
with its position and its absolute URL. The list comes from the first source that gives it:

1. the list given by the controller of the page (`JsonLd\Mapping\JsonLdItemList`);
2. the first resolver that handles the page (`JsonLd\Mapping\ItemListResolverInterface`, by priority);
3. the source set on the row in the admin: a class of objects with a URL, a filter by relation, a field of order, a
   maximum.

Only the objects with a published URL that is not protected in the context of the page are kept, then the maximum
(100 at most). An empty `ItemList` is not written.

The controller gives its list before the `<head>` is rendered (service `JsonLdItemList`, public alias
`austral.seo.json_ld_item_list`, emptied at the end of the request):

```php
use Austral\SeoBundle\JsonLd\Mapping\JsonLdItemList;

public function list(NewsRepository $newsRepository, JsonLdItemList $jsonLdItemList): Response
{
  $news = $newsRepository->latest(10);
  $jsonLdItemList->setItems($news);

  return $this->render('news/list.html.twig', ['news' => $news]);
}
```

A resolver finds the objects of a page before it is rendered (content-block-bundle gives one for its blocks). It
returns `null` when it does not handle the page:

```php
use Austral\SeoBundle\JsonLd\JsonLdContext;
use Austral\SeoBundle\JsonLd\Mapping\ItemListResolverInterface;

final class AgendaItemListResolver implements ItemListResolverInterface
{
  public function __construct(private readonly EventRepository $events)
  {
  }

  public function resolve(JsonLdContext $context, int $limit): ?iterable
  {
    if (!$context->getObject() instanceof AgendaPage)
    {
      return null;
    }

    return $this->events->upcoming($limit);
  }
}
```

```yaml
services:
    App\JsonLd\AgendaItemListResolver:
        arguments:
            $events: '@App\Repository\EventRepository'
        tags:
            - { name: austral_seo.json_ld_item_list_resolver, priority: 0 }
```

**Filter by relation.** The source of the admin filters the objects by one relation of their class (a category, a tag,
an author...), chosen in a closed list (never a relation to a user account), with one or several of its objects (100
values at most, 500 in the select). One of the values is enough. Changing the relation needs two saves: the values of
the new relation are offered after the first one. The order is a field of text, date or number of the class.

#### Protected pages, translations and performance

- **Protected pages.** A protected page has no JSON-LD at all, from the module or from any other provider.
- **Translations.** The free texts of a row are in its translation (`JsonLdMappingTranslate`), one by language, with
  entity-translate-bundle. The target, the type, the domain, the sources, the variables and the fixed values (URL,
  date, number) are in the row, the same in every language.
- **Pages chosen.** The pages chosen of a row are in `JsonLdMappingObject` (`austral_seo_json_ld_mapping_object`), one
  entity by page (`object_id`), deleted with the row. A row of a URL keeps its page there too (one entity).
- **Performance.** A page reads its rows in one query, once by request: the rows of the whole site, of its class
  (every page, or the pages chosen that include it) and of its URLs, never the rows of the other objects. A page
  without object also costs this query (the rows of the whole site), without cache. The object of the page is loaded
  only for a row that is not a row of the whole site. The variables of the site are read once by request and context.
  A list reads 1000 objects at most to keep its maximum. Nothing is read when a service is created.

### Sitemap and robots.txt

| Route | Path | Content |
|-------|------|---------|
| `austral_seo_sitemap` | `/sitemap.xml` | The sitemap of the context of the host, or a sitemap index when the host serves several contexts or more than 50 000 URLs |
| `austral_seo_sitemap_context` | `/sitemap-{context}-{page}.xml` | A page of the sitemap of a context (`default_fr`, `domain-<id>_en`...) |
| `austral_seo_robots` | `/robots.txt` | The rules of `austral_seo.robots` and the line `Sitemap` |

The sitemap lists the URLs published, indexed, in the sitemap and not protected (also by a parent), with their last
change (`lastmod`) and their alternates in the other languages (`xhtml:link`). A context whose indexing is disabled
(`defaults.index: false`, or the setting of its domain) has no URL in the sitemaps and is not in the sitemap index.
The XML is kept in the pool `austral_cache.render` of cache-bundle when the cache is enabled, and dropped when a URL is
saved. The templates are overridden in `templates/bundles/AustralSeoBundle/sitemap/`.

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
the other editors see them read only. The command `austral:admin:roles` creates both roles. See [docs/protection.md](docs/protection.md) for the password form, the session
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

In the admin, the current user sees the contexts of the languages of his content (`ContentLanguages` of admin-bundle)
that every service tagged `austral_seo.url_context_scope` allows (`Context\UrlContextScopeInterface`, automatic for the
classes of the application; domain-bundle: the domains of the user). The other contexts are left out of the module of
the URLs (its sections, and a URL opened by its address answers 404), of the redirections (list, form, choice of the
context), of the page "SEO optimization" (403 for a user without context) and of the columns of the URLs of the lists
(`Bridge/Admin/AdminUrlContexts`). The website, the sitemap and the generation of the URLs see every context.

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
| `seo/json-ld` | `/austral-admin/seo/json-ld` | The structured data (JSON-LD) of the whole site, the types of page (all their pages or pages chosen) and the URLs, with the defaults of the entities (see [Structured data (JSON-LD)](#structured-data-json-ld)). Its child `seo/json-ld/customize` (no page, no navigation) is the action "Customize"; it has the roles of `seo/json-ld` |

In the modules of the entities with a URL:

- the form gets a fieldset by URL (SEO with the preview of the result of Google and the counter of characters,
  search engines, social networks, protection), the status of the URLs and a button to open each published page;
  the keys of the internal links are shown to the root users. A parent that is not allowed is an error of the form;
- the form of a saved object gets a fieldset "Structured data" in the column on the right: the number of types
  enabled for this page and a button to the list of `seo/json-ld` filtered on it. It is shown only to the users who can
  list `seo/json-ld`;
- the list gets a column of the status of the URL by context (named "URL status" with a single context, the label of
  the context otherwise), changed from the list when the user has the toggle right of the module of the URLs (read
  only otherwise), a column "URL access" (padlock and context of each protected URL), always shown, and a filter on
  the status of the URLs. In the list of a translated entity with two languages of the content or more, the status is
  shown next to the code of each language in the column "Languages" of admin-bundle, changed by its arrow (same right),
  in place of the columns by context (with several sites: the site of the domain of the admin, else the first site of
  the object);
- the quick edit from the website (`<twig:Austral:QuickEdit/>`, see "Quick edit from the website" in the README of
  admin-bundle) opens the object of the URL displayed (the one kept by `UrlResolver::setRequestUrlParameter()`, as for
  `<twig:Austral:SeoHead />`) in its language, with the SEO of this URL only: status, browser title and description with
  the preview of Google, index and follow, protection (read only without its role).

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
language) with the title, the description, the status and the path of the URL. The values of the object are read in the
language of the URL, which is in the `language` field. Only the published and public URLs are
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
- **Variables of the structured data.** A text typed in the admin is never Twig nor an expression: only the variables
  of the closed list are replaced, read with PropertyAccess on their declared path. A user of the admin cannot read
  another field of an object. The secret fields, the personal data and the user accounts are left out unless a
  listener of `JsonLdVariablesEvent` adds them. A row of the whole site is read without object: no `%object.…%` of
  such a row is ever written on a page.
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

Austral V4 is designed and maintained by Matthieu Beurel. Parts of the code, tests and documentation were written with the assistance of Claude (Anthropic); every change is reviewed by the maintainer.
