<?php
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/config.php') ? 0 : 4);
