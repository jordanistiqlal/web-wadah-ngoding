<?php
// ============================================
// FILE: function.php - LENGKAP DENGAN S3
// ============================================

use Dotenv\Dotenv;
use Aws\S3\S3Client;
use Aws\Exception\AwsException;

require 'vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__);
$getenv = $dotenv->load();

$dbHost = $getenv['DB_HOST'];
$dbUser = $getenv['DB_USER'];
$dbPass = $getenv['DB_PASS'];
$dbName = $getenv['DB_NAME'];

// Penghubung database
$conn = mysqli_connect($dbHost, $dbUser, $dbPass, $dbName);

function query($query){
    global $conn;
    $result = mysqli_query($conn,$query);
    $rows =[];
    while ( $row = mysqli_fetch_assoc($result)){
        $rows[] = $row;
    }
    return $rows;
}

// ============================================
// S3 CLIENT FUNCTIONS
// ============================================
function getS3Client() {
    $config = [
        'version' => 'latest',
        'region'  => $_ENV['AWS_DEFAULT_REGION'] ?? 'SouthJkt-a',
        'endpoint' => rtrim($_ENV['AWS_ENDPOINT'], '/'),
        'signature_version' => 'v4',
        'credentials' => [
            'key'    => $_ENV['AWS_ACCESS_KEY_ID'],
            'secret' => $_ENV['AWS_SECRET_ACCESS_KEY'],
        ],
    ];

    if (!empty($_ENV['AWS_ENDPOINT'])) {
        $config['endpoint'] = $_ENV['AWS_ENDPOINT'];
        $config['use_path_style_endpoint'] = filter_var(
            $_ENV['AWS_USE_PATH_STYLE_ENDPOINT'] ?? true, 
            FILTER_VALIDATE_BOOLEAN
        );
    }

    return new S3Client($config);
}


function getS3Url($filename, $folder = 'projects') {
    if (!$filename) return '';

    $s3 = getS3Client();

    $key = "$folder/$filename";

    try {
        $cmd = $s3->getCommand('GetObject', [
            'Bucket' => $_ENV['AWS_BUCKET'],
            'Key'    => $key,
        ]);

        $request = $s3->createPresignedRequest($cmd, '+60 seconds');

        return (string) $request->getUri();
    } catch (\Exception $e) {
        return 'ERROR: ' . $e->getMessage();
    }
}



function deleteFromS3($filename, $folder = 'projects') {
    if (empty($filename)) {
        return false;
    }
    
    try {
        $s3Client = getS3Client();
        $s3Client->deleteObject([
            'Bucket' => $_ENV['AWS_BUCKET'],
            'Key'    => $folder . '/' . $filename
        ]);
        return true;
    } catch (AwsException $e) {
        error_log("Error deleting from S3: " . $e->getMessage());
        return false;
    }
}

// ============================================
// UPLOAD FUNCTIONS
// ============================================

function upload($imgname) {
    $NAMAFILE = $_FILES[$imgname]['name'];
    $UKURANFILE = $_FILES[$imgname]['size'];
    $error = $_FILES[$imgname]['error'];
    $tmpName = $_FILES[$imgname]['tmp_name'];

    if ($error === 4) {
        echo "<script>alert('Pilih Gambar terlebih dahulu !');</script>";
        return false;
    }

    $ekstensiGambarvalid = ['jpg', 'png', 'jpeg', 'jfif', 'webp'];
    $ekstensiGambar = explode('.', $NAMAFILE);
    $ekstensiGambar = strtolower(end($ekstensiGambar));
    
    if (!in_array($ekstensiGambar, $ekstensiGambarvalid)) {
        echo "<script>alert('Yang anda Upload bukan gambar yang sesuai');</script>";
        return false;
    }

    if ($UKURANFILE > 5000000) {
        echo "<script>alert('Ukuran Gambar terlalu besar (max 5MB)');</script>";
        return false;
    }

    $namaFileBaru = uniqid() . '_' . time() . '.' . $ekstensiGambar;

    try {
        $s3Client = getS3Client();
        
        $result = $s3Client->putObject([
            'Bucket' => $_ENV['AWS_BUCKET'],
            'Key'    => 'projects/' . $namaFileBaru,
            'SourceFile' => $tmpName,
            'ContentType' => mime_content_type($tmpName)
        ]);

        return $namaFileBaru;
        
    } catch (AwsException $e) {
        echo "<script>alert('Error upload ke S3: " . addslashes($e->getMessage()) . "');</script>";
        return false;
    }
}

function uploadMultiple($imgname) {
    if (!isset($_FILES[$imgname]['name']) || empty($_FILES[$imgname]['name'][0])) {
        return [];
    }

    $namaFiles = $_FILES[$imgname]['name'];
    $ukuranFiles = $_FILES[$imgname]['size'];
    $errors = $_FILES[$imgname]['error'];
    $tmpNames = $_FILES[$imgname]['tmp_name'];

    $uploadedFiles = [];

    foreach ($namaFiles as $key => $namaFile) {
        if ($errors[$key] === 4) {
            continue;
        }

        $ekstensiGambarvalid = ['jpg', 'png', 'jpeg', 'jfif', 'webp'];
        $ekstensiGambar = explode('.', $namaFile);
        $ekstensiGambar = strtolower(end($ekstensiGambar));
        
        if (!in_array($ekstensiGambar, $ekstensiGambarvalid)) {
            continue;
        }

        if ($ukuranFiles[$key] > 5000000) {
            continue;
        }

        $namaFileBaru = uniqid() . '_' . time() . '_' . $key . '.' . $ekstensiGambar;

        try {
            $s3Client = getS3Client();
            
            $result = $s3Client->putObject([
                'Bucket' => $_ENV['AWS_BUCKET'],
                'Key'    => 'projects/' . $namaFileBaru,
                'SourceFile' => $tmpNames[$key],
                'ACL'    => 'public-read',
                'ContentType' => mime_content_type($tmpNames[$key])
            ]);

            $uploadedFiles[] = $namaFileBaru;
            
        } catch (AwsException $e) {
            error_log("Error uploading file to S3: " . $e->getMessage());
            continue;
        }
    }

    return $uploadedFiles;
}

// ============================================
// TAMBAH DATA
// ============================================

function tambah($data){
    global $conn;
    
    $user_id = htmlspecialchars($data["user_id_add"]);
    $app = htmlspecialchars($data["app_add"]);
    $author = htmlspecialchars($data["author_add"]);
    $link = htmlspecialchars($data["link_add"]);
    $tags = htmlspecialchars($data["tagsarea_add"]);
    $deskripsi = htmlspecialchars($data["deskripsi_add"]);
    $github = htmlspecialchars($data["github_add"]);
    $flow = htmlspecialchars($data["flow_add"]);
    $tanggal = date("Y-m-d H:i:s");
    $jenis = implode(", ", $data['jenis_add']);

    // Upload gambar utama ke S3
    $GAMBAR = upload('GAMBAR');
    if (!$GAMBAR) {
        return false;
    }

    // Insert data utama
    $query = "INSERT INTO datawebsite VALUES (
        null, '$app', '$author', '$link', '$GAMBAR', '$tanggal', 
        '$jenis', '$tags', '$user_id', 0, 0, '$github', '$deskripsi', 
        '$flow', 1, '$tanggal', '$tanggal', null
    )";
    
    mysqli_query($conn, $query);
    $induk_id = mysqli_insert_id($conn);

    // Upload galleries ke S3
    $galleries = uploadMultiple('galleries_add');
    
    if (!empty($galleries)) {
        foreach($galleries as $namaFileBaru){
            $galleriesQuery = "INSERT INTO galleries VALUES (
                null, '$induk_id', '$namaFileBaru', '$tanggal', '$tanggal'
            )";
            mysqli_query($conn, $galleriesQuery);
        }
    }

    return mysqli_affected_rows($conn);
}

// ============================================
// UPDATE DATA
// ============================================

function update($data){
    global $conn;
    
    $id = $data["id_app"];
    $app = htmlspecialchars($data["app"]);
    $author = htmlspecialchars($data["author"]);
    $link = htmlspecialchars($data["link"]);
    $github = htmlspecialchars($data["github"]);
    $deskripsi = htmlspecialchars($data["deskripsi"]);
    $tags = htmlspecialchars($data["tagsarea"]);
    $tanggal = date("Y-m-d H:i:s");
    $jenis = htmlspecialchars($data["jenis"]);
    $GAMBARLAMA = htmlspecialchars($data["GAMBARLAMA"]);
    $flow = htmlspecialchars($data["flow"]);
    $status = isset($data["status"]) ? $data["status"] : 'off';
    $status = ($status == "on" ? 0 : 1);

    // Handle gambar utama
    if ($_FILES['GAMBAR']['error'] === 4) {
        $GAMBAR = $GAMBARLAMA;
    } else {
        // Hapus gambar lama dari S3
        if ($GAMBARLAMA) {
            deleteFromS3($GAMBARLAMA, 'projects');
        }
        
        // Upload gambar baru
        $GAMBAR = upload('GAMBAR');
        if (!$GAMBAR) {
            $GAMBAR = $GAMBARLAMA;
        }
    }

    // Handle galleries
    if (isset($_FILES['add_img']) && !empty($_FILES['add_img']['name'][0])) {
        // Hapus galleries lama dari database dan S3
        $oldGalleries = query("SELECT galleries_img FROM galleries WHERE induk_id = $id");
        
        foreach ($oldGalleries as $old) {
            deleteFromS3($old['galleries_img'], 'projects');
        }
        
        mysqli_query($conn, "DELETE FROM galleries WHERE induk_id = $id");
        
        // Upload galleries baru
        $galleries = uploadMultiple('add_img');
        
        if (!empty($galleries)) {
            foreach ($galleries as $gallery) {
                $queryGallery = "INSERT INTO galleries VALUES (
                    null, '$id', '$gallery', '$tanggal', '$tanggal'
                )";
                mysqli_query($conn, $queryGallery);
            }
        }
    }

    // Update data utama
    $query = "UPDATE datawebsite SET 
        app = '$app',
        author = '$author',
        deskripsi = '$deskripsi',
        link = '$link',
        gambar = '$GAMBAR',
        updated_at = '$tanggal',
        github_url = '$github',
        jenis = '$jenis',
        tools = '$tags',
        flow = '$flow',
        status = '$status'
        WHERE id = $id
    ";

    mysqli_query($conn, $query);
    return mysqli_affected_rows($conn);
}

// ============================================
// HAPUS DATA
// ============================================

function hapus($id){
    global $conn;
    
    // Ambil data gambar
    $dataWeb = query("SELECT gambar FROM datawebsite WHERE id = $id");
    $galleries = query("SELECT galleries_img FROM galleries WHERE induk_id = $id");
    
    // Hapus gambar utama dari S3
    if (!empty($dataWeb) && $dataWeb[0]['gambar']) {
        deleteFromS3($dataWeb[0]['gambar'], 'projects');
    }
    
    // Hapus galleries dari S3
    foreach ($galleries as $gallery) {
        deleteFromS3($gallery['galleries_img'], 'projects');
    }
    
    // Hapus dari database
    mysqli_query($conn, "DELETE FROM galleries WHERE induk_id = $id");
    mysqli_query($conn, "DELETE FROM datawebsite WHERE id = $id");
    
    return mysqli_affected_rows($conn);
}

// ============================================
// FUNGSI LAINNYA
// ============================================

function cari($keyword){
    $query = "SELECT * FROM datawebsite 
              WHERE app LIKE '%$keyword%' 
              OR jenis LIKE '%$keyword%' 
              OR link LIKE '%$keyword%' 
              OR tools LIKE '%$keyword%' 
              OR author LIKE '%$keyword%'";
    return query($query);
}

function register($data){
    global $conn;
    
    $username = strtolower(stripslashes($data["username"]));
    $email = strtolower(stripslashes($data["email"]));
    $password = mysqli_real_escape_string($conn, $data["pass"]);
    $password2 = mysqli_real_escape_string($conn, $data["pass2"]);
    $insert_at = date('Y-m-d H:i:s');

    $result = mysqli_query($conn, "SELECT username FROM user 
                                    WHERE username = '$username' AND email = '$email'");
    
    if (mysqli_fetch_assoc($result)) {
        echo "<script>alert('username sudah terdaftar');</script>";
        return false;
    }

    if ($password !== $password2) {
        echo "<script>alert('konfirmasi passsword tidak sesuai');</script>";
        return false;
    }

    $password = password_hash($password, PASSWORD_DEFAULT);

    mysqli_query($conn, "INSERT INTO user VALUES(
        '', '$username', '$email', 'img_profil/person-square.svg', 
        '$password', '$insert_at', '$insert_at', ''
    )");
    
    return mysqli_affected_rows($conn);
}

function addtools($data){
    $myarray = explode(',', $data);
    foreach ($myarray as $item) {
        echo '<span class="badge bg-primary" style="margin-right:3px;">' . trim($item) . '</span>';
    }
}
?>