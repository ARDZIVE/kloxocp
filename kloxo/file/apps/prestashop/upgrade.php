<?php
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/app/config/parameters.php') || is_dir(getenv('KLOXO_TARGET_DIR') . '/app') ? 0 : 4);
