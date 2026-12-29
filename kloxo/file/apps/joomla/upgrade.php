<?php
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/includes/app.php') || is_file(getenv('KLOXO_TARGET_DIR') . '/includes/framework.php') ? 0 : 4);
