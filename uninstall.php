<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Customer and project data is retained on uninstall by default.
 * A future explicit data-erasure setting may add an opt-in purge routine.
 * Never delete customer records and uploaded project material silently.
 */
