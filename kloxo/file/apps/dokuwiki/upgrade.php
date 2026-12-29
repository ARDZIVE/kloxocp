<?php
exit(is_file(getenv('KLOXO_TARGET_DIR') . '/doku.php') ? 0 : 4);
