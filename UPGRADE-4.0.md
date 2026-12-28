# Upgrade from 3.1 to 4.0

seo-bundle 4.0 is a complete rewrite: every class of 3.1 is removed or replaced, without compatibility layer. Read
the whole document before you update the database: the [database](#database) section explains how to keep the data.

## Requirements

- PHP 8.4 minimum
- Symfony 7.4
- Doctrine ORM 3
- austral/cache-bundle, austral/contracts, austral/entity-bundle, austral/entity-file-bundle,
  austral/entity-translate-bundle, austral/http-bundle and austral/tools-bundle 4.0

## Update the dependencies

```diff
- "austral/seo-bundle": "^3.1"
+ "austral/seo-bundle": "^4.0"
```

All `austral/*` packages must be upgraded to `^4.0` at the same time.

seo-bundle requires austral/entity-translate-bundle (the translations of the structured data). The Flex recipe registers
it at the installation only: in an existing application, register it in `config/bundles.php`, before seo-bundle:

```php
Austral\EntityTranslateBundle\AustralEntityTranslateBundle::class => ['all' => true],
Austral\SeoBundle\AustralSeoBundle::class => ['all' => true],
```

Import the routes of the bundle at the root of the site (the Flex recipe does it):

```yaml
# config/routes/austral_seo.yaml
austral_seo:
    resource: '@AustralSeoBundle/config/routes.yaml'
```

They declare `/sitemap.xml`, `/sitemap-{context}-{page}.xml`, `/robots.txt` and `POST /austral-seo/unlock`. Remove
the routes of the application on the same paths.

> **Warning:** a static file `public/robots.txt` or `public/sitemap.xml` is served by the web server before Symfony:
> the routes of the bundle are then never called. Delete these files.

## Breaking changes

### Configuration

The container parameter `austral_entity_seo` is renamed `austral_seo` (the root of the configuration is still
`austral_seo`). The XML namespace is `https://austral.dev/schema/dic/austral_seo`.

```bash
grep -rl 'austral_entity_seo' config/ src/ | xargs sed -i 's/austral_entity_seo/austral_seo/g'
```

`redirection.auto`, `redirection.allowed_domains`, `nb_characters.ref_title` and `nb_characters.ref_description` keep
their names; `ref_title` and `ref_description` must be integers. New keys: `languages`, `defaults`, `routes.page`,
`routes.homepage`, `protection.role`, `protection.session_ttl`, `robots.rules`, `robots.ai_profile` (see the
[README](README.md#configuration)).

`routes.page` (default `austral_website_page`) is the route of the pages, with the parameter `slug`, and
`routes.homepage` (default `austral_website_homepage`) the route of the URL whose path is empty. Set them when your
site uses other routes.

On a single domain, set the languages of the site in `austral_seo.languages` (the default locale of the application
otherwise): seo-bundle no longer reads the domains of http-bundle. With several domains, install domain-bundle 4: its
provider gives the contexts from the domains, and `austral_seo.languages` and `austral_seo.defaults` stay the fallback
(a site whose domain has no language, a setting that no domain sets).

### Entities of the application

The entities of the application are created from the skeletons `src/Skeleton/Entity/`, with PHP attributes. Replace
`src/Entity/Austral/SeoBundle/UrlParameter.php` and `Redirection.php`, and add `PasswordList.php`, `Password.php`,
`JsonLdMapping.php`, `JsonLdMappingTranslate.php` and `JsonLdMappingObject.php` (structured data, see
[New tables](#new-tables)):

Before:

```php
/**
 * @ORM\Table(name="austral_seo_url_parameter")
 * @ORM\Entity(repositoryClass="Austral\SeoBundle\Repository\UrlParameterRepository")
 * @ORM\HasLifecycleCallbacks
 */
class UrlParameter extends BaseUrlParameter
```

After:

```php
#[ORM\Table(name: 'austral_seo_url_parameter')]
#[ORM\UniqueConstraint(name: 'austral_seo_url_parameter_object', columns: ['domain_id', 'language', 'object_class', 'object_id'])]
#[ORM\UniqueConstraint(name: 'austral_seo_url_parameter_path', columns: ['domain_id', 'language', 'path'])]
#[ORM\Index(name: 'austral_seo_url_parameter_object_class_id', columns: ['object_class', 'object_id'])]
#[ORM\Entity(repositoryClass: UrlParameterRepository::class)]
#[ORM\HasLifecycleCallbacks]
class UrlParameter extends BaseUrlParameter
```

The indexes are declared on the entities of the application: keep them when you write your own class.

`UrlParameter`:

| 3.1 | 4.0 |
|-----|-----|
| `getObjectRelation()` / `setObjectRelation('Class::id')` | `getObjectClass()`, `getObjectId()` and their setters |
| `getStatus(): string`, constants `UrlParameterInterface::STATUS_*` | `getStatus(): PublicationStatus` (`Austral\Contracts\Enum\PublicationStatus`, same values) |
| `getSecurity()`, `getSecurityPassword()`, `getSecurityRole()` | `getAccess(): UrlAccess` (`public`, `protected`) and `getPasswordLists()`, see [Protection](#protection) |
| `getInCacheEnabled()`, `getIsVirtual()`, `getObjectKeyname()`, `getActionRelation()`, `getActionParameters()`, `getKeyLink()` | removed |
| domain of `FilterByDomainTrait` (http-bundle) | `getDomainId()` / `setDomainId()` of the entity, `null` on a single domain; `getContext(): UrlContext` |

`Redirection`:

| 3.1 | 4.0 |
|-----|-----|
| `getRelationEntityName()`, `getRelationEntityId()` | `getUrlParameter()`: the URL of the automatic redirection, `null` when it is deleted |
| `getStatusCode(): ?int` | `getStatusCode(): int`, 301 by default (302 and 410 possible) |
| domain of `FilterByDomainTrait` (http-bundle) | `getDomainId()`, always set except on a single domain |

### `#[UrlParameterObject]`

The annotation is removed; the attribute changes the order of its arguments and gets `route`.

Before:

```php
use Austral\SeoBundle\Annotation\UrlParameterObject;

/**
 * @UrlParameterObject(methodGenerateLastPath="getTitle", keyForObjectLink="Page", methodUrlName="getTitle")
 */
class Page extends Entity
```

After:

```php
use Austral\SeoBundle\Attribute\UrlParameterObject;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterAwareInterface;
use Austral\SeoBundle\Entity\Traits\UrlParameterTrait;

#[UrlParameterObject(methodGenerateLastPath: 'getTitle', methodUrlName: 'getTitle', keyForObjectLink: 'Page')]
class Page extends Entity implements UrlParameterAwareInterface
{
  use UrlParameterTrait;
}
```

```bash
grep -rl 'Austral\\SeoBundle\\Annotation\\UrlParameterObject' src/ \
  | xargs sed -i 's/Austral\\SeoBundle\\Annotation\\UrlParameterObject/Austral\\SeoBundle\\Attribute\\UrlParameterObject/g'
```

Then write the attribute in place of the annotation by hand.

> **Warning:** in 3.1, the arguments were `(methodGenerateLastPath, keyForObjectLink, methodUrlName)`; in 4.0 they are
> `(methodGenerateLastPath, methodUrlName, keyForObjectLink, route)`. An attribute written with positional arguments,
> `#[UrlParameterObject('getTitle', 'Page', 'getName')]`, still compiles but swaps the key of the links and the name
> of the URL. Use named arguments.

`#[UrlParameterAction]` and `@UrlParameterAction` are removed (they were never used): delete them.

### Entity traits

`EntitySeoTrait` and `EntityRobotTrait` are removed. The SEO and the robots of a page are the fields of its URL
(`seoTitle`, `seoDescription`, `seoCanonical`, `isIndex`, `isFollow`, `inSitemap`, `status`).

> **Warning:** the columns of these traits on the tables of your entities (`ref_title`, `ref_description`, `ref_url`,
> `ref_url_last`, `canonical`, `homepage_id`, `status`, `is_index`, `is_follow`, `in_sitemap`) are dropped by the next
> `doctrine:migrations:diff`. Keep them until their values are moved, see [Database](#database).

`UrlParameterTrait`:

| 3.1 | 4.0 |
|-----|-----|
| `getUrlParameter(string $domainId = 'master', ?string $language = null): ?UrlParameter` | `getUrlParameter(?UrlContext $context = null): ?IndexedUrl` (the current context by default) |
| `addUrlParameter()`, `getUrlParameters()`, `setUrlParameters()` | removed |

The entity implements `UrlParameterAwareInterface`. `getUrlParameter()` reads the compact index of the URLs, without
SQL query, and never creates a URL.

> **Warning:** `IndexedUrl` has the id, path, name, status, access, language and domain of the URL, not its SEO
> fields. A template that reads `page.urlParameter.seoTitle` gives an empty value without `strict_variables`, without
> error. Use `<twig:Austral:SeoHead />` or `SeoMetadata` for the SEO of the page, and the entity manager
> `austral.entity_manager.url_parameter` when you need the entity.

`TreePageInterface` only requires `getTreePageParent(?string $domainId = null): ?TreePageInterface` (`"current"` is no
longer a value). `TreePageParentTrait::addTreePageParent($parent, ?string $domainId = null)` returns the object.

### Texts of a URL

The SEO title, description and canonical and the social title and description are saved as typed, not as HTML. A template
that prints them with `|raw` must no longer do it.

Convert the values already saved **once** for the whole project, after a backup of the database (command of entity-bundle):

```bash
php bin/console austral:entity:decode-text --dry-run
php bin/console austral:entity:decode-text
```

### Links: `austral_path()` and `austral_url()`

The route is no longer an argument: it is the route of the entity (`#[UrlParameterObject(route: ...)]`) or
`austral_seo.routes.page`.

| 3.1 | 4.0 |
|-----|-----|
| `austral_path(route, object, parameters, domainId = 'current', relative = false)` | `austral_path(target, parameters = {}, context = null)` |
| `austral_url(route, object, parameters, domainId = 'current', schemeRelative = false)` | `austral_url(target, parameters = {}, context = null)` |

```diff
- <a href="{{ austral_path('austral_website_page', page) }}">
+ <a href="{{ austral_path(page) }}">
```

```bash
grep -rlE "austral_(path|url)\(\s*'austral_website_page'" templates/ \
  | xargs sed -i -E "s/austral_(path|url)\(\s*'austral_website_page'\s*,\s*/austral_\1(/g"
```

> **Warning:** check the other calls by hand (`grep -rn "austral_path\|austral_url" templates/`):
> - a call with another route now uses the route of the entity: set `#[UrlParameterObject(route: ...)]` on the entity,
>   or the page links to `austral_seo.routes.page`;
> - a call with a route and without object must become `path()` or `url()` of Symfony;
> - the domain (`'current'`, an id) is replaced by a `UrlContext`; the relative and scheme-relative forms are no longer
>   arguments (`UrlGenerator::generate()` takes a reference type in PHP).

### Services

The services are defined explicitly; their ids are the class names, private. Only the public aliases can be fetched
from the container.

| 3.1 | 4.0 |
|-----|-----|
| `austral.seo.config` | unchanged (`SeoConfiguration`) |
| `austral.entity_manager.url_parameter`, `austral.entity_manager.redirection` | unchanged |
| — | `austral.entity_manager.password_list` |
| `austral.seo.routing` (`AustralRouting`) | `austral.seo.url_generator` (`Routing\UrlGenerator`: `path()`, `url()`, `generate()`) |
| `austral.seo.url_parameter.management` (`UrlParameterManagement`) | removed: `austral.seo.url_resolver` (`Routing\UrlResolver`) to find the URL of a path, `Index\UrlIndex` to find the URL of an object |
| `austral.seo.redirection.management`, `austral.seo.url_parameter.migrate` | removed |
| `twig.extension.seo` | removed: `Twig\SeoExtension` |
| `austral.seo.allowed_domain.validator`, `austral.seo.url_parameter.event_subscriber`, `austral.seo.doctrine.listener`, `austral.seo.entity_mapping.listener`, `austral.seo.elastic_search.listener`, `austral.seo.entity_manager.listener`, `austral.seo.query_builder.listener`, `austral.seo.url_parameter_form_type`, `austral.seo.url_parameter.command`, `austral.seo.configuration_checker.listener`, `austral.seo.dashboard.listener`, `austral.seo.module.listener`, `austral.seo.form.listener` | removed |

```diff
- $container->get('austral.seo.routing')->getPath('austral_website_page', $page)
+ $urlGenerator->path($page)   // Austral\SeoBundle\Routing\UrlGenerator
```

The URL context replaces the domain id: `Context\UrlContextProviderInterface` gives the current context and the
contexts of the site. On a site with several domains, install domain-bundle 4: its bridge with seo-bundle replaces the
default provider (see the section "URL contexts (seo-bundle)" of its README).

### Generation of the URLs

The URLs are generated only when the objects are written (flush, copy, command), never when they are read. A URL is
unique in its context (domain + language): a path already taken gets a suffix (`-2`, `-3`...). Each URL has its own
last segment; a change in one domain or language is not copied to the others.

When the domain of an object changes (its form, or the page "Unattached elements" of domain-bundle), its URLs in the
contexts it no longer has are deleted, without redirection: its old site answers a 404 for them, and their paths are
free again. An object without any context (its site is disabled) keeps its URLs. `austral:seo:generate` never deletes
them.

The command is renamed:

```bash
grep -rl 'austral:seo:url-parameter' . --include='*.sh' --include='*.yaml' --include='*.yml' --include='Makefile' \
  | xargs sed -i 's/austral:seo:url-parameter/austral:seo:generate/g'
```

`austral:seo:generate` takes an optional `--context=<key>` (`default_fr`, `domain-<id>_en`...).

The events `austral.seo.url_parameter.start` and `austral.seo.url_parameter.finish` (`UrlParameterEvent`) are removed.

> **Warning:** a listener of the application on these events is no longer called, without error.

### Redirections

A redirection always belongs to a context (domain + language). Its destination is an internal path, with an optional
query and fragment (`/search?q=shoes`), or an absolute `http`/`https` URL whose host is in
`austral_seo.redirection.allowed_domains`. `\`, spaces, control characters, `//` at the start, `@` in the authority
and other schemes are refused: `Redirection::setUrlDestination()` stores `null` for such a value. An internal
destination is stored without the `/` around its path: the site builds the `Location` with a `/` before it, and the
prefix of its routes when they have one (`/{_locale}/{slug}`).

The form of a redirection refuses an empty destination (but for a 410) and a destination that is its own source;
`UrlResolver::resolve()` ignores a redirection to itself already in the database.

The messages of `AllowedDomain` are translation keys of the domain `validators`
(`austral_seo.allowed_domain.not_allowed`, `austral_seo.allowed_domain.invalid`).

### SEO of the pages, sitemap and robots.txt

The SEO tags of a page are rendered by `<twig:Austral:SeoHead />` (`Seo\SeoMetadata`), with `hreflang`. The sitemap and
robots.txt are served by seo-bundle (see [Update the dependencies](#update-the-dependencies)). The pages of a context
whose indexing is disabled are not in the sitemap.

`<twig:Austral:SeoHead />` also renders `twitter:site` and the JSON-LD of the page (the structured data set in the
module "Structured data", and the nodes of the JSON-LD providers of the application: see the README and
[Structured data (JSON-LD)](#structured-data-json-ld)). The accounts of the social networks of social-network-bundle
3.1 (not ported to 4.0) are now in website-bundle, which gives them to seo-bundle as the variable of the site
`site.sameAs` (`JsonLd\Variable\SiteVariableProviderInterface`); the sharing fields of a page (social title,
description and image) are the fields of its URL. The errors of the JSON-LD are logged on the channel `austral_seo`:
add it to your Monolog handlers.

### Structured data (JSON-LD)

The JSON-LD is set in the admin module "Structured data" (`seo/json-ld`), or by default on the entities with
`#[JsonLd]`. A protected page (its URL, or a URL above it) has no JSON-LD at all: `JsonLdCollector` calls no
provider, those of the application included.

1. Create the entities of the application `JsonLdMapping`, `JsonLdMappingTranslate` and `JsonLdMappingObject` (see
   [Entities of the application](#entities-of-the-application)) and the tables (see [Database](#database)).
2. Create the roles of the module (see [Administration](#administration-admin-bundle-4)).
3. Create the structured data of the site in the module: at least an `Organization` and a `WebSite` on the homepage
   (target: the type of page of the homepage, with the homepage as page chosen: every language). Their defaults
   (`%site.name%`, `%site.url%`, `%site.logo%`, `%site.sameAs%`) give the values of the site. A row is created in two
   steps (target, type of page, domain and type, then the rest); its target and its type are then fixed.
   The targets are the whole site, a type of page (every page, or pages chosen) and a URL (see the module
   "Structured data" in the README). A row of the whole site also applies to the pages without object; it has the
   variables `%page.…%` and `%site.…%` only.
4. Test the homepage and a page of each type with the test of the rich results of Google (link in the form of a row).

> **Warning:** the JSON-LD of a site is empty until its rows exist. A site that relied on the `Organization` and the
> `WebSite` produced by seo-bundle (earlier 4.x-dev) loses them until their rows are created.

`site.name` (the name of the `Organization` and of the `WebSite` by default) comes from the first provider that gives
it: the name of the domain with domain-bundle (priority 10), then website-bundle (0), then the title suffix of
seo-bundle (-100). With domain-bundle, check the names of the domains.

A type of the catalog is disabled by its key:

```yaml
# config/packages/austral_seo.yaml
austral_seo:
    json_ld:
        types:
            faq_page: false
```

#### From an earlier 4.x-dev

| Earlier 4.x-dev | 4.0 |
|-----------------|-----|
| `JsonLd\Provider\OrganizationJsonLdProvider` (`Organization` and `WebSite` on the homepage) | removed: create the rows `Organization` and `WebSite` of the homepage in the module "Structured data". The `@id` `<homepage URL>#organization` and `<homepage URL>#website` are kept |
| `Seo\SocialProfileProviderInterface`, set with an alias of the interface | `JsonLd\Variable\SiteVariableProviderInterface`, set with the tag `austral_seo.site_variable_provider` and a priority |
| `getSocialProfileUrls(UrlContext $context): array` | `getSiteValues()` returns `[SiteVariables::SAME_AS => $urls]` (`site.sameAs`) |
| `getOrganizationName(UrlContext $context): ?string` | `getSiteValues()` returns `[SiteVariables::NAME => $name]` (`site.name`) |
| — | `getSiteVariables(): array`, the variables added to the standard ones (`[]` when none) |
| `new SocialProfiles($urlContextProvider, $socialProfileProvider)` | `new SocialProfiles($siteVariables)` (`JsonLd\Variable\SiteVariables`) |
| the JSON-LD providers (`JsonLdProviderInterface`) are called on every page | not called on a protected page: such a page has no JSON-LD |

A provider of social profiles of the application:

```bash
grep -rl 'Seo\\SocialProfileProviderInterface' src/ | xargs -r sed -i \
  's/Austral\\SeoBundle\\Seo\\SocialProfileProviderInterface/Austral\\SeoBundle\\JsonLd\\Variable\\SiteVariableProviderInterface/g'
```

Then write its methods by hand:

```diff
- class SocialProfileProvider implements SocialProfileProviderInterface
+ class SocialProfileProvider implements SiteVariableProviderInterface
  {
-   public function getSocialProfileUrls(UrlContext $context): array { ... }
-   public function getOrganizationName(UrlContext $context): ?string { ... }
+   public function getSiteVariables(): array
+   {
+     return [];
+   }
+
+   public function getSiteValues(UrlContext $context): array
+   {
+     return [
+       SiteVariables::SAME_AS => [...],   // the URLs of the profiles
+       SiteVariables::NAME => '...',      // the name of the organization
+     ];
+   }
  }
```

And replace the alias of the interface by the tag:

```diff
  # config/services.yaml
  services:
-     Austral\SeoBundle\Seo\SocialProfileProviderInterface:
-         alias: App\Seo\SocialProfileProvider
+     App\Seo\SocialProfileProvider:
+         tags:
+             - { name: austral_seo.site_variable_provider, priority: 20 }
```

> **Warning:** the alias `Austral\SeoBundle\Seo\SocialProfileProviderInterface` is removed (also by website-bundle):
> a service that injects it fails when the container is compiled. Inject `JsonLd\Variable\SiteVariables`.

Choose the priority: above 10 to replace domain-bundle, above 0 to replace website-bundle. A provider that gives an
empty value leaves the variable to the next one.

### Protection

The columns `security`, `security_password` and `security_role` of `UrlParameter` are removed. A URL is `public` or
`protected`; a protected URL is opened by the role `austral_seo.protection.role` (`ROLE_SEO_PROTECTED_ACCESS` by
default) or `ROLE_ROOT`, or by a password of one of its password lists (see [docs/protection.md](docs/protection.md)).
Give the role to the users who must see every protected page.

The protection is checked only when the site sets the URL of the request
(`UrlResolver::setRequestUrlParameter()`) before `kernel.controller`.

> **Warning:** the protections of 3.1 are not converted: a page protected in 3.1 is public in 4.0 until its access and
> its password lists are set again.

### Administration (admin-bundle 4)

The modules are added by `prepend()`; the parameters of 3.1 are not kept:

| 3.1 | 4.0 |
|-----|-----|
| `austral.admin.modules.entity_seo_bundle.seoConfig.*.enabled: false` | `austral_admin: { modules: { seo: { children: { url: { enabled: false } } } } }` |
| `austral.admin.class.seo.class`, `austral.admin.class.redirection.class` | `austral_admin: { modules: { seo: { children: { url: { class: App\Admin\UrlParameterAdmin } } } } }` |
| `austral.admin.class.urlConflict.class` | removed: the paths are unique, there are no conflicts |
| module `seo/seo` (`Admin\SeoAdmin`) | module `seo/url` (`Bridge\Admin\UrlParameterAdmin`) |
| module `seo/redirection` (`Admin\RedirectionAdmin`) | module `seo/redirection` (`Bridge\Admin\RedirectionAdmin`) |
| module `seo/url-conflict` (`Admin\UrlConflictAdmin`) | removed |
| — | module `seo/password-list` (`Bridge\Admin\PasswordListAdmin`) |

> **Warning:** the parameters `austral.admin.class.*` and `austral.admin.modules.entity_seo_bundle.*` are ignored
> without error: an Admin class of the application set there is no longer used. Move it to `austral_admin.modules`.

The roles follow the path of the module (rule of admin-bundle 4): the redirections keep `ROLE_SEO_REDIRECTION...`; the
module of the URLs, renamed `url`, uses the roles `ROLE_SEO_URL...`, and the password lists `ROLE_SEO_PASSWORD_LIST...`.
Run `php bin/console austral:admin:roles` to create them, then give them to the groups that had the roles of the
module `seo/seo`. The role `ROLE_SEO_PROTECTION` is needed to change the protection of a URL in the SEO forms. The command
also creates it, with the role of `austral_seo.protection.role` (`ROLE_SEO_PROTECTED_ACCESS` by default).

The module "Structured data" (`seo/json-ld`, new) has the roles `ROLE_SEO_JSON_LD...`: give them to the users who set
the structured data. Its child `seo/json-ld/customize` (the action "Customize" of the defaults) uses the same roles.
The form of an object with a URL gets the fieldset "Structured data" (column on the right) for the users who can list
this module. An application that builds `Bridge\Admin\Listener\FormListener` itself can pass the new optional
argument `$jsonLdObjectLink`.

The templates of 3.1 (`@AustralSeo/Admin/...`, `@AustralSeo/Form/...`, `@AustralSeo/List/...`) are removed.

> **Warning:** an override of these templates in `templates/bundles/AustralSeoBundle/` is no longer used, without
> error. The templates of 4.0 are in `templates/admin/`, `templates/components/`, `templates/protection/` and
> `templates/sitemap/` of the bundle (kebab-case).

The 3.1 classes `Column\UrlParameterStatus`, `Form\Field\PathField` and `Form\Type\UrlParameterFormType` are removed:
the lists of the objects with a URL get their status columns, the column "URL access" and the status filter from the
bridge, and their forms get the SEO fieldsets.

In the list of a translated entity with two languages of the content or more, the status of the URLs is no longer a
column by context (`urlStatus_<context>`, as in 3.1): it is shown next to the code of each language in the column
"Languages" of admin-bundle (`ListConfigurator::LANGUAGES_COLUMN`), whose arrow changes it (same right: the toggle of
the module of the URLs). With several sites, the language shows the URL of the site of the domain of the admin, else of
the first site of the object.

> **Warning:** an Admin or a listener that reads or moves the columns `urlStatus_<context>` of such a list (e.g.
> `$mapper->get('urlStatus_default_fr')`) no longer finds them: use `$event->getLanguagesColumn()?->getStatus('fr')`,
> or `$event->removeLanguagesColumn()` in `configureListMapper()` to keep the columns by context. The export, the
> entities that are not translated and the sites with one language are unchanged.

### Elasticsearch

The listener is in `Bridge\ElasticSearch\` and loaded only when elastic-search-bundle is enabled. Only the published
and public URLs are indexed, each one in its language: reindex after the upgrade
(`php bin/console austral:elastic-search --drop --create --hydrate`).

## Database

The table names `austral_seo_url_parameter` and `austral_seo_redirection` do not change. The migration of the data of
3.1 (object relations, domains, protections, values of `EntitySeoTrait` and `EntityRobotTrait`) will be provided later
by upgrade-bundle.

> **Warning:** `doctrine:migrations:diff` drops the removed columns and creates the new ones: the values of
> `object_relation`, of the domain column, of `relation_entity_*` and of the columns of the traits are lost. Back up the
> database, then, before you run the migration, edit it (or prepare the tables) so that nothing is dropped before the
> data are moved:
> - rename the domain column instead of dropping it and creating `domain_id`;
> - add the new `NOT NULL` columns as nullable, fill them, then make them `NOT NULL`;
> - create the unique indexes after the data are filled: the paths in conflict in 3.1 (same domain, language and path)
>   must be renamed first, or the index cannot be created;
> - keep the removed columns until their values are moved, and drop them after (a later diff proposes it again).
>
> On a single domain, the URLs and the redirections of 4.0 have `domain_id` `NULL`.

### `austral_seo_url_parameter`

| Change | Columns |
|--------|---------|
| Removed | `object_relation` (replaced by `object_class` + `object_id`), `object_keyname`, `action_relation`, `security`, `security_password`, `security_role`, `in_cache_enabled` |
| Changed | `domain_id` keeps its 3.1 name (mapped by `FilterByDomainTrait` of http-bundle 3.1 as `VARCHAR(255)`) and becomes `VARCHAR(40)`, nullable. Check that no value is longer than 40 characters before the migration (invalid values such as `<id>/fr` exist in some 3.1 databases), and that the 3.1 value `for-all-domains` is handled by the data migration |
| Added | `object_class` (`VARCHAR(255) NOT NULL`), `object_id` (`VARCHAR(64) NOT NULL`), `is_tree_view` (`BOOLEAN NOT NULL DEFAULT 1`), `access` (`VARCHAR(20) NOT NULL DEFAULT 'public'`), `cropper_data` (JSON, nullable, crop of the social image) |
| Changed | `language` `NOT NULL`; `is_index`, `is_follow`, `in_sitemap` default `1` |
| Kept | `id`, `path`, `path_last`, `name`, `status` (same values: `published`, `unpublished`, `draft`), `seo_title`, `seo_description`, `seo_canonical`, `social_title`, `social_description`, `social_image`, `created`, `updated` |
| Indexes | unique `austral_seo_url_parameter_object` (`domain_id`, `language`, `object_class`, `object_id`); unique `austral_seo_url_parameter_path` (`domain_id`, `language`, `path`); `austral_seo_url_parameter_object_class_id` (`object_class`, `object_id`) |

### `austral_seo_redirection`

| Change | Columns |
|--------|---------|
| Removed | `relation_entity_name`, `relation_entity_id` (replaced by `url_parameter_id`) |
| Changed | `domain_id` keeps its 3.1 name (mapped by `FilterByDomainTrait` of http-bundle 3.1 as `VARCHAR(255)`) and becomes `VARCHAR(40)`, nullable. Check that no value is longer than 40 characters before the migration (invalid values such as `<id>/fr` exist in some 3.1 databases), and that the 3.1 value `for-all-domains` is handled by the data migration |
| Added | `url_parameter_id` (`VARCHAR(40)`, nullable, foreign key to `austral_seo_url_parameter.id`, `ON DELETE SET NULL`) |
| Changed | `status_code` `NOT NULL DEFAULT 301`; `is_active` and `is_auto_generate` `NOT NULL DEFAULT 0`; `language` `NOT NULL` |
| Kept | `id`, `url_source`, `url_destination`, `created`, `updated` |
| Indexes | `austral_seo_redirection_source` (`domain_id`, `language`, `url_source`, `is_active`) |

### New tables

| Table | Columns |
|-------|---------|
| `austral_seo_password_list` | `id`, `name`, `created`, `updated` |
| `austral_seo_password` | `id`, `password_list_id` (foreign key, `ON DELETE CASCADE`), `label`, `hash`, `is_active` (default `1`), `expires_at`, `created`, `updated` |
| `austral_seo_url_parameter_password_list` | `url_parameter_id`, `password_list_id` (foreign keys, `ON DELETE CASCADE`) |
| `austral_seo_json_ld_mapping` | `id`, `target` (`VARCHAR(16) NOT NULL DEFAULT 'class'`: `site`, `class`, `url`), `object_class`, `url_parameter_id` (foreign key, `ON DELETE CASCADE`), `domain_id`, `type_key`, `property_values` (JSON), `list_source` (JSON), `is_enabled` (default `1`), `position`, `created`, `updated`; index `austral_seo_json_ld_mapping_object_class` (`object_class`) |
| `austral_seo_json_ld_mapping_translate` | `id`, `master_id` (foreign key to `austral_seo_json_ld_mapping`), `language`, `is_referent`, `texts` (JSON), `created`, `updated` |
| `austral_seo_json_ld_mapping_object` | `id`, `mapping_id` (`NOT NULL`, foreign key to `austral_seo_json_ld_mapping`, `ON DELETE CASCADE`), `object_id` (`VARCHAR(64) NOT NULL`): the pages chosen of a row, and the page of a row of a URL; index `austral_seo_json_ld_mapping_object_object_id` (`object_id`); unique `austral_seo_json_ld_mapping_object_mapping` (`mapping_id`, `object_id`) |

The entities of the three JSON-LD tables come from the skeletons of the bundle
(`src/Skeleton/Entity/JsonLdMapping.php`, `JsonLdMappingTranslate.php` and `JsonLdMappingObject.php`). The recipe
creates them at the installation only: in an existing application, copy them to `src/Entity/Austral/SeoBundle/` and
replace `##php##` by `<?php`. Without them, Doctrine does not start. Another class is set with the parameters `austral.entity.json_ld_mapping.class`,
`austral.entity.json_ld_mapping_translate.class` and `austral.entity.json_ld_mapping_object.class`.

Then:

```bash
php bin/console doctrine:migrations:diff
# edit the migration as explained above
php bin/console doctrine:migrations:migrate
```

Run `php bin/console austral:seo:generate` only once the URLs of 3.1 are moved to the new columns: on rows without
`object_class` and `object_id`, it creates new URLs, with new paths, beside the old ones.
