<?php
/** FAQ storage for the question, answer, category and ordering. */
namespace HWS\BaseTools\ContentTypes\Faq;

use Hexa\PluginCore\Fields\Field;

/** The title and editor supply question and answer, with a numeric Core order field. */
final class FaqFields {
    public const ORDER = 'hws_faq_order';

    /** Use the same order in the editor, shortcode and structured data. */
    public static function group(): array {
        return [
            'key' => 'group_hws_faq', 'title' => 'FAQ details',
            'location' => [ [ [ 'param' => 'post_type', 'operator' => '==', 'value' => 'faq' ] ] ],
            'fields' => [ [
                'key' => 'field_hws_faq_order', 'name' => self::ORDER, 'type' => 'number',
                'label' => 'Display order', 'default_value' => 0, 'min' => 0, 'step' => 1,
            ] ],
        ];
    }

    /** Older records without an explicit order sort first, then by title. */
    public static function order( \WP_Post $post ): array {
        return [ (int) Field::get( self::ORDER, $post->ID ), $post->post_title, $post->ID ];
    }
}
