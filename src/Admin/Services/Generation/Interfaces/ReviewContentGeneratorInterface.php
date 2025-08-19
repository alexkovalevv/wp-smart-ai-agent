<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

interface ReviewContentGeneratorInterface {
    /**
     * Generate cleaned review text using template prompt, context variables and previous texts.
     *
     * @param string $prompt_template
     * @param array  $vars {product_title, product_description, author_name}
     * @param string $provider
     * @param string $model
     * @param string[] $previous_texts
     * @return array|\WP_Error { text:string }
     */
    public function generate_review( string $prompt_template, array $vars, string $provider, string $model, array $previous_texts );
}
