<?php

/**
 * The install.php dropin can replace wp_install_defaults(): if this runs during
 * `wp core install`, the dropin was in place before WordPress was installed.
 */
function wp_install_defaults($user_id)
{
    update_option('e2e_install_dropin', 'used');
}
