<?php
include __DIR__ . '/app_header.php';
include __DIR__ . '/app_sidebar.php';

if (! empty($page)) {
    echo view($page, $data ?? []);
} else {
    echo $pageContent ?? '';
}

include __DIR__ . '/app_footer.php';
