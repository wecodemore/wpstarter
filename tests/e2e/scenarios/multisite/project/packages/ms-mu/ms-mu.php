<?php

const E2E_MS_MU = true;

add_action(
    'wp_head',
    static function (): void {
        printf('<meta name="e2e-blog-id" content="%d">', get_current_blog_id());
    }
);
