<?php
namespace WCSAA\Admin\Services\Generation\Interfaces;

if ( ! defined( 'ABSPATH' ) ) { exit; }

interface ReviewPersisterInterface {
    /** Insert successful review: creates WP comment, updates caches, stores DB row. */
    public function persist_success( int $product_id, string $author_name, string $review_text, int $rating, string $provider, string $model ): void;
    /** Insert error row into DB with optional generated text. */
    public function persist_error( int $product_id, ?string $author_name, ?string $review_text, string $provider, string $model, string $error_message, ?int $rating = null ): void;
}
