<?php

/*
 * This file is part of the Austral Seo Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\SeoBundle\DependencyInjection;

use Austral\SeoBundle\Robots\RobotsTxtBuilder;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Seo Configuration.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @final
 */
class Configuration implements ConfigurationInterface
{
  /**
   * Role of the users who open every protected URL, by default ("protection.role").
   */
  public const string PROTECTION_ROLE = 'ROLE_SEO_PROTECTED_ACCESS';

  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_seo');

    $treeBuilder->getRootNode()
      ->children()
        ->arrayNode('languages')
          ->info('Languages of the site on a single domain (SingleSiteUrlContextProvider): one URL context by language, the locale of the application when empty.')
          ->scalarPrototype()->cannotBeEmpty()->end()
        ->end()
        ->arrayNode('defaults')
          ->info('SEO settings of the URL contexts on a single domain (SingleSiteUrlContextProvider).')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('index')->defaultTrue()->info('Pages can be indexed by the search engines')->end()
            ->booleanNode('follow')->defaultTrue()->info('The search engines can follow the links of the pages')->end()
            ->scalarNode('title_suffix')->defaultNull()->info('Added to the title of every page but the homepage')->end()
            ->scalarNode('title_suffix_homepage')->defaultNull()->info('Added to the title of the homepage')->end()
          ->end()
        ->end()
        ->arrayNode('routes')
          ->info('Routes of the URLs; an entity changes the route of its pages with #[UrlParameterObject(route: ...)].')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('page')
              ->info('Route of the pages, with the parameter "slug" (path of the URL)')
              ->cannotBeEmpty()
              ->defaultValue('austral_website_page')
            ->end()
            ->scalarNode('homepage')
              ->info('Route of the URL whose path is empty (the homepage), without the parameter "slug"')
              ->cannotBeEmpty()
              ->defaultValue('austral_website_homepage')
            ->end()
          ->end()
        ->end()
        ->arrayNode('redirection')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('auto')->defaultTrue()->info('A redirection is created when the path of a URL changes')->end()
            ->arrayNode('allowed_domains')
              ->info('Hosts allowed as destination of an absolute redirection (validator AllowedDomain)')
              ->scalarPrototype()->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('protection')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('role')
              ->info('Role of the users who open every protected URL, the only ones to open a protected URL without password list (ROLE_ROOT always does)')
              ->cannotBeEmpty()
              ->defaultValue(self::PROTECTION_ROLE)
            ->end()
            ->integerNode('session_ttl')->min(0)->defaultValue(0)->info('Seconds a password stays valid in the session, 0 for the life of the session')->end()
          ->end()
        ->end()
        ->arrayNode('robots')
          ->addDefaultsIfNotSet()
          ->children()
            ->arrayNode('rules')
              ->info('Groups of rules of robots.txt: user_agent (one or several), allow and disallow (paths)')
              ->arrayPrototype()
                ->children()
                  ->arrayNode('user_agent')
                    ->beforeNormalization()->castToArray()->end()
                    ->requiresAtLeastOneElement()
                    ->scalarPrototype()->cannotBeEmpty()->end()
                  ->end()
                  ->arrayNode('allow')->scalarPrototype()->end()->end()
                  ->arrayNode('disallow')->scalarPrototype()->end()->end()
                ->end()
              ->end()
            ->end()
            ->enumNode('ai_profile')
              ->info('Robots of the AI: open (all allowed), cited (search and citation allowed, training refused), closed (all refused)')
              ->values(RobotsTxtBuilder::AI_PROFILES)
              ->defaultValue(RobotsTxtBuilder::AI_PROFILE_OPEN)
            ->end()
          ->end()
        ->end()
        ->arrayNode('json_ld')
          ->addDefaultsIfNotSet()
          ->children()
            ->arrayNode('types')
              ->info('Types of the catalog of the JSON-LD by key, all enabled by default; false disables one: it disappears from the admin and its mappings are ignored (kept in the database)')
              ->example(['faq_page' => false])
              ->useAttributeAsKey('key')
              ->booleanPrototype()->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('nb_characters')
          ->addDefaultsIfNotSet()
          ->children()
            ->integerNode('ref_title')->min(1)->defaultValue(70)->info('Characters advised for the title of a page')->end()
            ->integerNode('ref_description')->min(1)->defaultValue(150)->info('Characters advised for the description of a page')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
