<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

interface ProductContextProviderInterface {
    /**
     * @param int $product_id
     * @return array|null {title:string, description:string, post:WP_Post}
     */
    public function get_context( int $product_id ): ?array;
}
