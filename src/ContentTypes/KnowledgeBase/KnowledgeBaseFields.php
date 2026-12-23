<?php
/** Knowledge article field definitions. */
namespace HWS\BaseTools\ContentTypes\KnowledgeBase;

/** Preserve native article storage and existing metadata without duplicating publication fields. */
final class KnowledgeBaseFields {
    /** Keep the original editor, revision and media controls. */
    public static function supports(): array {
        return [ 'title', 'author', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ];
    }

    /** Core stores the optional editorial summary separately from the article body. */
    public static function group(): array {
        return [
            'key' => 'group_hws_knowledge_base', 'title' => 'Knowledge Base',
            'location' => [ [ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'knowledge-base' ] ] ],
            'fields' => [ [
                'key' => 'field_hws_knowledge_base_summary', 'name' => 'hws_knowledge_base_summary',
                'label' => 'Article summary', 'type' => 'textarea',
            ] ],
        ];
    }
}
