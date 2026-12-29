<?php
// WordPress applies database updates on the next request.
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/wp-includes/version.php') ? 0 : 4);
