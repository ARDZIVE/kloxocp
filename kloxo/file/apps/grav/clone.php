<?php
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/index.php') ? 0 : 4);
