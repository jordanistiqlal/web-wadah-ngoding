<?php
declare(strict_types=1);

/**
 * Pintu masuk API publik portofolio (baca saja). Dipetakan dari .htaccess:
 * /profile, /stats, /experiences, /languages, /certifications, /technologies, /projects, /projects/featured, /projects/{slug}
 */
define('NO_SESSION', true);
require __DIR__ . '/app/bootstrap.php';

PublicApi::serve();
