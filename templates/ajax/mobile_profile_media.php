<?php
declare(strict_types=1);
require_once __DIR__.'/../configs/api.php';
require_once __DIR__.'/../configs/config.php';
require_once __DIR__.'/../configs/mobile_media_auth.php';
require_once __DIR__.'/../configs/upload_helpers.php';
require_once __DIR__.'/../configs/social_schema.php';
apiMethod('POST'); $user=requireMobileMediaIdentity($pdo); session_write_close();
try {
    ensureSocialSchema($pdo);
    $name=trim((string)($_POST['nome']??'')); $email=trim((string)($_POST['email']??'')); $visibility=$_POST['status_visibilidade']??'visivel';
    if(mb_strlen($name)<2||mb_strlen($name)>150||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($visibility,['visivel','oculto'],true))apiReply(422,['message'=>'Dados do perfil inválidos.']);
    $id=(int)$user['id_usuario'];
    $q=$pdo->prepare('SELECT 1 FROM usuario WHERE email_usuario=? AND id_usuario<>?');$q->execute([$email,$id]);if($q->fetchColumn())apiReply(422,['message'=>'Email já utilizado.']);
    $avatar=storeImageUpload($_FILES['foto_perfil']??[],'avatars');if($avatar)stageStoredUpload($avatar);
    $banner=storeImageUpload($_FILES['banner_perfil']??[],'profiles/banners');if($banner)stageStoredUpload($banner);
    $pdo->prepare('UPDATE usuario SET nm_usuario=?,email_usuario=?,status_visibilidade=?,foto_perfil=COALESCE(?,foto_perfil),banner_perfil=COALESCE(?,banner_perfil) WHERE id_usuario=?')->execute([$name,$email,$visibility,$avatar,$banner,$id]);commitStoredUploads();
    $q=$pdo->prepare('SELECT id_usuario,nm_usuario,email_usuario,tp_usuario,dt_usuario,foto_perfil,banner_perfil,status_visibilidade FROM usuario WHERE id_usuario=?');$q->execute([$id]);
    apiReply(200,['sucesso'=>true,'usuario'=>$q->fetch()]);
} catch(RuntimeException $e){apiReply(422,['message'=>'Não foi possível salvar o perfil ou a mídia.']);} catch(Throwable $e){error_log($e->getMessage());apiReply(500,['message'=>'Falha ao salvar perfil.']);}
