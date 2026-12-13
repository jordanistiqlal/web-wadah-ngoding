<?php 
require 'function.php';

$id = $_GET['id'];
$data = query("SELECT * FROM datawebsite WHERE id = $id")[0];
$galleries = query("SELECT * FROM galleries WHERE induk_id = $id");

// Tambahkan URL S3
$data['gambar_url'] = getS3Url($data['gambar'], 'projects');

foreach ($galleries as &$gallery) {
    $gallery['gambar_url'] = getS3Url($gallery['galleries_img'], 'projects');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $data['app'] ?> - Detail</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0-beta3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="shortcut icon" href="img/ngo2.png">
</head>
<body>
    <div class="container mt-5">
        <div class="row mb-4">
            <div class="col-12">
                <a href="index.php" class="btn btn-secondary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-left-short" viewBox="0 0 16 16">
                      <path fill-rule="evenodd" d="M12 8a.5.5 0 0 1-.5.5H5.707l2.147 2.146a.5.5 0 0 1-.708.708l-3-3a.5.5 0 0 1 0-.708l3-3a.5.5 0 1 1 .708.708L5.707 7.5H11.5a.5.5 0 0 1 .5.5"/>
                    </svg>
                    Kembali
                </a>
            </div>
        </div>
        <h1><?= $data['app'] ?></h1>
        
        <!-- Gambar Utama dari S3 -->
        <div class="row">
            <div class="col-md-8">
                <img src="<?= $data['gambar_url'] ?>" class="img-fluid" alt="<?= $data['app'] ?>">
            </div>
            <div class="col-md-4">
                <h5>Informasi</h5>
                <p><strong>Creator:</strong> <?= $data['author'] ?></p>
                <p><strong>Jenis:</strong> <?= $data['jenis'] ?></p>
                <p><strong>Link:</strong> <a href="<?= $data['link'] ?>" target="_blank">Visit</a></p>
                <?php if($data['github_url']): ?>
                <p><strong>Github:</strong> <a href="<?= $data['github_url'] ?>" target="_blank">View Code</a></p>
                <?php endif; ?>
                
                <p><strong>Tools:</strong></p>
                <p>
                    <?php 
                    $tools = explode(',', $data['tools']);
                    foreach($tools as $tool): 
                    ?>
                        <span class="badge bg-primary"><?= trim($tool) ?></span>
                    <?php endforeach; ?>
                </p>
            </div>
        </div>
        
        <!-- Deskripsi -->
        <div class="row mt-4">
            <div class="col-12">
                <h5>Deskripsi</h5>
                <p><?= nl2br($data['deskripsi']) ?></p>
            </div>
        </div>
        
        <!-- Gallery dari S3 -->
        <?php if(!empty($galleries)): ?>
        <div class="row mt-4">
            <div class="col-12">
                <h5>Gallery</h5>
            </div>
            <?php foreach($galleries as $gallery): ?>
            <div class="col-md-3 mb-3">
                <img src="<?= $gallery['gambar_url'] ?>" 
                     class="img-thumbnail" 
                     alt="Gallery" 
                     style="cursor: pointer;"
                     onclick="window.open('<?= $gallery['gambar_url'] ?>', '_blank')">
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        
        <!-- Flow -->
        <?php if($data['flow']): ?>
        <div class="row mt-4">
            <div class="col-12">
                <h5>Flow / Documentation</h5>
                <div><?= htmlspecialchars_decode($data['flow']) ?></div>
            </div>
        </div>
        <?php endif; ?>
        
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.0-beta3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>