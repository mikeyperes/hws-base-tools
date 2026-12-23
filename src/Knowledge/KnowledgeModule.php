<?php
/** Bind the two optional public collections to WordPress and shared Core services. */
namespace HWS\BaseTools\Knowledge;

use Hexa\PluginCore\CoreContracts\ModuleInterface;
use Hexa\PluginCore\SchemaTools\SchemaPage;
use Hexa\PluginCore\ShortcodeRegistry\ShortcodeDefinition;
use Hexa\PluginCore\ShortcodeRegistry\ShortcodeRegistry;

/** Only enabled features attach rendering hooks. No CSS or JavaScript is required. */
final class KnowledgeModule implements ModuleInterface {
    /** Register the settings endpoint, catalog, source provider and request hooks. */
    public function register(): void {
        add_action( 'admin_post_' . KnowledgeSettings::OPTION, [ KnowledgeSettings::class, 'save' ] );
        add_filter( 'hexa_knowledge_sources', [ KnowledgeSettings::class, 'sources' ] );
        add_action( 'init', [ self::class, 'init' ], 15 );
        add_action( 'update_option_' . KnowledgeSettings::OPTION, [ self::class, 'invalidate' ], 10, 2 );
        add_action( 'add_option_' . KnowledgeSettings::OPTION, [ self::class, 'invalidate' ], 10, 2 );
    }

    /** Category-only setting changes must refresh rewrite rules on the next initialized request. */
    public static function invalidate( $old, $new ): void {
        if ( ! is_array( $old ) || (bool) ( $old['categories'] ?? false ) !== (bool) ( $new['categories'] ?? false ) ) {
            delete_option( 'hws_content_type_settings_rewrite_signature' );
        }
    }

    /** Keep shortcode examples and actual callback names aligned. */
    public static function catalog(): ShortcodeRegistry {
        $registry = new ShortcodeRegistry();
        $registry->add( new ShortcodeDefinition( 'hws_faq_list', 'FAQ list', '[hws_faq_list category="{input}"]', 'Display ordered answers by category slug.', 'FAQ category slug', '', 'Category' ) );
        $registry->add( new ShortcodeDefinition( 'hws_knowledge_index', 'Knowledge Base index', '[hws_knowledge_index]', 'Articles by knowledge category.', 'Current site' ) );
        return $registry;
    }

    /** Attach public hooks only after both the registration and the public switch agree. */
    public static function init(): void {
        foreach ( self::catalog()->all() as $tag => $definition ) {
            add_shortcode( $tag, 'hws_faq_list' === $tag ? [ FaqList::class, 'render' ] : [ KnowledgeIndex::class, 'render' ] );
        }
        if ( ! KnowledgeSettings::on( 'public' ) || ! is_post_type_viewable( 'knowledge-base' ) ) {
            return;
        }
        if ( KnowledgeSettings::on( 'categories' ) ) {
            KnowledgeArticle::routes();
        }
        if ( KnowledgeSettings::on( 'index' ) ) {
            add_action( 'template_redirect', [ KnowledgeIndex::class, 'archive' ], 20 );
        }
        if ( KnowledgeSettings::on( 'breadcrumbs' ) ) {
            add_filter( 'the_content', [ KnowledgeArticle::class, 'prepend' ], 12 );
        }
        if ( KnowledgeSettings::on( 'article_schema' ) ) {
            SchemaPage::register( 'hws_base_tools_knowledge', [ KnowledgeArticle::class, 'schema' ], 20 );
        }
    }
}
