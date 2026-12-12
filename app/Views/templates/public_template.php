<?php
include __DIR__ . '/public_header.php';

if (! empty($page)) {
    echo view($page, $data ?? []);
} else {
    echo $pageContent ?? '';
}

include __DIR__ . '/public_footer.php';
