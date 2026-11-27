<?php
declare(strict_types=1);
require_once __DIR__ . '/../configs/api.php';
require_once __DIR__ . '/../configs/config.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function optionalSocialTableExists(PDO $pdo, string $table): bool
{
    $statement = $pdo->prepare('SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = ?');
    $statement->execute([$table]);
    return (bool) $statement->fetchColumn();
}

function respond(bool $ok, array $data = [], int $status = 200): never
{
    global $pdo, $uid;
    if ($ok && isset($pdo, $uid)) {
        try {
            // Os módulos mobile podem estar ausentes em instalações apenas web.
            $filterKeys = ['posts', 'users', 'messages', 'comments', 'members', 'chats'];
            if (array_intersect_key($data, array_flip($filterKeys)) && optionalSocialTableExists($pdo, 'social_relacoes_usuario')) {
                $query = $pdo->prepare('SELECT IF(id_usuario=?,id_usuario_alvo,id_usuario)
                    FROM social_relacoes_usuario WHERE st_bloqueado=1 AND (id_usuario=? OR id_usuario_alvo=?)');
                $query->execute([$uid, $uid, $uid]);
                $blocked = array_flip(array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN)));
                foreach ($filterKeys as $key) {
                    if (empty($data[$key])) continue;
                    $idKey = $key === 'chats' ? 'outro_usuario_id' : 'id_usuario';
                    $data[$key] = array_values(array_filter($data[$key],
                        static fn (array $item): bool => !isset($blocked[(int) ($item[$idKey] ?? 0)])));
                }
            }

            if (!empty($data['reports']) && optionalSocialTableExists($pdo, 'mobile_denuncias_comunidade')) {
                $query = $pdo->prepare('SELECT id_denuncia AS id, nm_criador AS nome_criador
                    FROM mobile_denuncias_comunidade WHERE id_comunidade=? AND id_denunciante=?');
                $attachmentQuery = optionalSocialTableExists($pdo, 'mobile_denuncia_anexos')
                    ? $pdo->prepare('SELECT id_anexo, nm_arquivo_original AS nome_original
                        FROM mobile_denuncia_anexos WHERE id_denuncia=? ORDER BY id_anexo')
                    : null;
                foreach ($data['reports'] as &$report) {
                    if ($report['tipo_alvo'] !== 'comunidade') continue;
                    $query->execute([(int) $report['id_alvo'], (int) $report['id_denunciante']]);
                    $communityReport = $query->fetch();
                    if (!$communityReport) continue;
                    $report['criador_nome'] = $communityReport['nome_criador'];
                    if ($attachmentQuery) {
                        $attachmentQuery->execute([(int) $communityReport['id']]);
                        $report['anexos'] = $attachmentQuery->fetchAll();
                    }
                }
                unset($report);
            }

            if (!empty($data['posts']) && optionalSocialTableExists($pdo, 'social_post_anexos')) {
                $columns = $pdo->query('SHOW COLUMNS FROM social_post_anexos')->fetchAll(PDO::FETCH_COLUMN);
                $path = in_array('ds_caminho', $columns, true) ? 'ds_caminho' : 'caminho';
                $name = in_array('nm_arquivo', $columns, true) ? 'nm_arquivo' : 'nome_arquivo';
                $mime = in_array('cd_tipo_mime', $columns, true) ? 'cd_tipo_mime' : 'mime_type';
                $order = in_array('nr_ordem', $columns, true) ? 'nr_ordem' : 'ordem';
                $query = $pdo->prepare("SELECT `$path` AS caminho, `$name` AS nome_arquivo, `$mime` AS mime_type
                    FROM social_post_anexos WHERE id_post=? ORDER BY `$order`");
                foreach ($data['posts'] as &$post) {
                    $query->execute([(int) $post['id_post']]);
                    $post['anexos'] = $query->fetchAll();
                }
                unset($post);
            }
        } catch (Throwable $error) {
            error_log('LibrasHub web filtro social: ' . $error->getMessage());
        }
    }
    apiReply($status, ['ok' => $ok] + $data);
}
require_once __DIR__.'/../configs/mobile_media_auth.php';
$mobileMediaWrite = enableMobileMediaWrite($pdo, ['create_public_post','post','send','create_community','update_community','feed_public','feed_unified','feed','post_detail','messages']);
if(empty($_SESSION['usuario_id']))respond(false,['message'=>'Sessão expirada.'],401);
require_once __DIR__.'/../configs/config.php';require_once __DIR__.'/../configs/social_schema.php';require_once __DIR__.'/../configs/upload_helpers.php';try { ensureSocialSchema($pdo); } catch (Throwable $error) { error_log($error->getMessage()); respond(false, ['message' => 'Banco social indisponível.'], 503); } $uid=(int)$_SESSION['usuario_id'];
if(empty($_SESSION['social_csrf']))$_SESSION['social_csrf']=bin2hex(random_bytes(24));
function input(): array
{
    if (!str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) return $_POST;
    try {
        $data = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        respond(false, ['message' => 'JSON inválido.'], 400);
    }
    if (!is_array($data) || (array_is_list($data) && $data !== [])) {
        respond(false, ['message' => 'Envie um objeto JSON.'], 400);
    }
    return $data;
}
function requireCsrf(array $data): void
{
    apiMethod('POST');
    if (empty($GLOBALS['mobileMediaWrite'])) apiCsrf('social_csrf', $data['csrf'] ?? null);
}

/** Serializa as operações deste usuário ou par com um bloqueio transacional. */
function lockSocialUser(PDO $pdo, int $user): void
{
    $statement = $pdo->prepare('SELECT id_usuario FROM usuario WHERE id_usuario = ? FOR UPDATE');
    $statement->execute([$user]);
    if (!$statement->fetchColumn()) {
        $pdo->rollBack();
        respond(false, ['message' => 'Usuário não encontrado.'], 404);
    }
}
function canCreate(PDO $pdo,int $uid):bool{if(strcasecmp((string)($_SESSION['usuario_tipo']??''),'Administrador')===0)return true;$s=$pdo->prepare("SELECT u.is_community_user OR EXISTS(SELECT 1 FROM usuario_roles ur JOIN roles r ON r.id_role=ur.id_role WHERE ur.id_usuario=u.id_usuario AND r.slug IN('comunitario','administrador')) FROM usuario u WHERE u.id_usuario=?");$s->execute([$uid]);return (bool)$s->fetchColumn();}
function isBlockedWeb(PDO $pdo,int $viewer,int $other):bool{
 if($viewer===$other)return false;
 try { $s=$pdo->prepare('SELECT 1 FROM social_relacoes_usuario WHERE st_bloqueado=1 AND ((id_usuario=? AND id_usuario_alvo=?) OR (id_usuario=? AND id_usuario_alvo=?)) LIMIT 1');
 $s->execute([$viewer,$other,$other,$viewer]); return (bool)$s->fetchColumn(); } catch (PDOException $error) { if ($error->getCode() === "42S02") return false; throw $error; }
}
function requireWebContact(PDO $pdo,int $viewer,int $other):void{
 if(isBlockedWeb($pdo,$viewer,$other))respond(false,['message'=>'Usuário indisponível.'],403);
}
function member(PDO $pdo,int $chat,int $uid):void{$s=$pdo->prepare('SELECT 1 FROM social_chat_membros WHERE id_chat=? AND id_usuario=?');$s->execute([$chat,$uid]);if(!$s->fetchColumn())respond(false,['message'=>'Você não participa deste chat.'],403);$list=$pdo->prepare('SELECT id_usuario FROM social_chat_membros WHERE id_chat=? AND id_usuario<>?');$list->execute([$chat,$uid]);foreach($list->fetchAll(PDO::FETCH_COLUMN) as $other)requireWebContact($pdo,$uid,(int)$other);}
function uploadMedia(array $file,string $kind):array{if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return [null,null,null];if(($file['error']??1)!==UPLOAD_ERR_OK)respond(false,['message'=>'Falha no upload.'],422);$max=$kind==='sticker'?2*1024*1024:40*1024*1024;if(($file['size']??0)>$max)respond(false,['message'=>$kind==='sticker'?'Figurinha deve ter até 2 MB.':'Mídia deve ter até 40 MB.'],422);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$allowed=$kind==='sticker'?['image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif']:['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif','video/mp4'=>'mp4','video/webm'=>'webm'];if(!isset($allowed[$mime]))respond(false,['message'=>'Formato de mídia não permitido.'],422);if(str_starts_with($mime,'image/')&&$kind!=='sticker'&&($file['size']??0)>8*1024*1024)respond(false,['message'=>'Imagem deve ter até 8 MB.'],422);$dir=dirname(__DIR__,2).'/static/uploads/social/chat';if(!is_dir($dir)&&!mkdir($dir,0775,true))respond(false,['message'=>'Armazenamento indisponível.'],500);$name=bin2hex(random_bytes(18)).'.'.$allowed[$mime];if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name))respond(false,['message'=>'Não foi possível salvar a mídia.'],500);stageStoredUpload('../static/uploads/social/chat/'.$name);return ['../static/uploads/social/chat/'.$name,$mime,(int)$file['size']];}
function uploadPostMedia(array $file,bool $communityOnly=false):array{if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return [null,null];if(($file['error']??1)!==UPLOAD_ERR_OK)respond(false,['message'=>'Falha no envio da mídia.'],422);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$allowed=['image/jpeg'=>['jpg','imagem',8*1024*1024],'image/png'=>['png','imagem',8*1024*1024],'image/webp'=>['webp','imagem',8*1024*1024],'video/mp4'=>['mp4','video',40*1024*1024]];$allowed['image/gif']=['gif','imagem',8*1024*1024];$allowed['video/webm']=['webm','video',40*1024*1024];if(!isset($allowed[$mime]))respond(false,['message'=>'Use JPG, PNG, WebP, GIF, MP4 ou WebM.'],422);[$ext,$type,$max]=$allowed[$mime];if(($file['size']??0)>$max)respond(false,['message'=>$type==='video'?'O vídeo deve ter até 40 MB.':'A imagem deve ter até 8 MB.'],422);$dir=dirname(__DIR__,2).'/static/uploads/social/feed';if(!is_dir($dir)&&!mkdir($dir,0775,true))respond(false,['message'=>'Armazenamento indisponível.'],500);$name=bin2hex(random_bytes(20)).'.'.$ext;if(!move_uploaded_file($file['tmp_name'],$dir.'/'.$name))respond(false,['message'=>'Não foi possível salvar a mídia.'],500);stageStoredUpload('../static/uploads/social/feed/'.$name);return ['../static/uploads/social/feed/'.$name,$type];}
function sharedPostAttachments(PDO $pdo, array $files, bool $community): array {
    if (!is_array($files['name'] ?? null)) $files = empty($files) ? [] : array_map(static fn($v)=>[$v],$files);
    $names=$files['name']??[]; if(count($names)>10) respond(false,['message'=>'Máximo de 10 mídias.'],422);
    $result=[];
    foreach($names as $i=>$name) {
        $file=[]; foreach(['name','tmp_name','size','error','type'] as $key) $file[$key]=$files[$key][$i]??null;
        [$url,$type]=uploadPostMedia($file,$community);
        if($url) $result[]=['url'=>$url,'type'=>$type,'name'=>mb_substr(basename((string)$name),0,180),'mime'=>(new finfo(FILEINFO_MIME_TYPE))->file(dirname(__DIR__,2).'/'.substr($url,3))];
    }
    return $result;
}
function persistSharedPost(PDO $pdo, int $uid, ?int $community, string $text, array $files): int {
    $media=sharedPostAttachments($pdo,$files,$community!==null);
    if($text===''&&!$media)respond(false,['message'=>'Escreva algo ou selecione uma mídia.'],422);
    if(count($media)>1) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS social_post_anexos (id_anexo BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,id_post BIGINT UNSIGNED NOT NULL,caminho VARCHAR(255) NOT NULL,nome_arquivo VARCHAR(255) NOT NULL,mime_type VARCHAR(100) NOT NULL,ordem INT NOT NULL DEFAULT 0,INDEX(id_post),FOREIGN KEY(id_post) REFERENCES social_posts(id_post) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $cols=$pdo->query('SHOW COLUMNS FROM social_post_anexos')->fetchAll(PDO::FETCH_COLUMN);
        $fields=[];foreach([['ds_caminho','caminho'],['nm_arquivo','nome_arquivo'],['cd_tipo_mime','mime_type'],['nr_ordem','ordem']] as $options){$match=array_values(array_intersect($options,$cols));if(!$match)respond(false,['message'=>'Tabela de anexos incompatível.'],503);$fields[]='`'.$match[0].'`';}
        $insert=$pdo->prepare('INSERT INTO social_post_anexos(id_post,'.implode(',',$fields).') VALUES(?,?,?,?,?)');
    }
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO social_posts(id_comunidade,id_usuario,conteudo,midia_url,midia_tipo) VALUES(?,?,?,?,?)')->execute([$community,$uid,$text,$media[0]['url']??null,$media[0]['type']??null]);
    $id=(int)$pdo->lastInsertId();
    if(isset($insert))foreach($media as $i=>$a)$insert->execute([$id,$a['url'],$a['name'],$a['mime'],$i]);
    $pdo->commit();commitStoredUploads();return $id;
}
function isAdministrator():bool{return strcasecmp(trim((string)($_SESSION['usuario_tipo']??'')),'Administrador')===0;}
function requireAdministrator():void{global $pdo,$uid; $s=$pdo->prepare('SELECT tp_usuario FROM usuario WHERE id_usuario=?');$s->execute([$uid]);if(strcasecmp(trim((string)$s->fetchColumn()),'Administrador')!==0)respond(false,['message'=>'Apenas administradores podem realizar esta ação.'],403);}
function activePunishment(PDO $pdo,int $user,string $type):?array{$s=$pdo->prepare("SELECT id_punicao,tipo,motivo,inicio_em,expira_em FROM usuario_punicoes WHERE id_usuario=? AND tipo=? AND revogada_em IS NULL AND expira_em>NOW() ORDER BY expira_em DESC LIMIT 1");$s->execute([$user,$type]);$row=$s->fetch();return $row?:null;}
function requirePermission(PDO $pdo,int $user,string $type):void{$punishment=activePunishment($pdo,$user,$type);if(!$punishment)return;$label=$type==='cadastrar_locais'?'cadastrar locais':'publicar ou comentar';respond(false,['message'=>'Sua permissão para '.$label.' está suspensa até '.date('d/m/Y H:i',strtotime((string)$punishment['expira_em'])).'. Motivo: '.(string)$punishment['motivo']],403);}
/** Participação ativa é obrigatória para ler ou interagir com uma comunidade. */
function requireCommunityMembership(PDO $pdo, int $community, int $uid): array
{
    $query = $pdo->prepare("SELECT c.*, m.papel,
        (SELECT COUNT(*) FROM social_comunidade_membros cm
         WHERE cm.id_comunidade = c.id_comunidade AND cm.status = 'ativo') AS membros
        FROM social_comunidades c
        JOIN social_comunidade_membros m ON m.id_comunidade = c.id_comunidade
        WHERE c.id_comunidade = ? AND m.id_usuario = ? AND m.status = 'ativo'");
    $query->execute([$community, $uid]);
    $row = $query->fetch();
    if (!$row) {
        respond(false, ['message' => 'Esta comunidade está disponível apenas para participantes aprovados.'], 403);
    }
    return $row;
}

/** O papel global ou uma atribuição de moderador jamais concede a posse. */
function managedCommunity(PDO $pdo, int $community, int $uid): array
{
    $record = requireCommunityMembership($pdo, $community, $uid);
    if ((int) $record['id_criador'] !== $uid) {
        respond(false, ['message' => 'Somente o criador pode gerenciar esta comunidade.'], 403);
    }
    return $record;
}

/** Only active owner/moderator can moderate. Global administrator can moderate content but cannot edit ownership settings. */
function canModerateCommunity(PDO $pdo,int $community,int $uid): bool {
    if (isAdministrator()) return true;
    $s=$pdo->prepare("SELECT c.id_criador,m.papel FROM social_comunidades c LEFT JOIN social_comunidade_membros m ON m.id_comunidade=c.id_comunidade AND m.id_usuario=? AND m.status='ativo' WHERE c.id_comunidade=?");
    $s->execute([$uid,$community]);$row=$s->fetch(PDO::FETCH_ASSOC);
    return (bool)$row && ((int)$row['id_criador']===$uid || in_array($row['papel'],['dono','moderador'],true));
}
/** Moderators cannot remove owners or other moderators. Only the creator can remove moderators. */
function assertCanRemoveCommunityMember(PDO $pdo,int $community,int $actor,int $target): void {
    if ($target<1 || $target===$actor) respond(false,['message'=>'Membro inválido.'],422);
    $s=$pdo->prepare('SELECT c.id_criador,m.papel,m.status FROM social_comunidades c JOIN social_comunidade_membros m ON m.id_comunidade=c.id_comunidade WHERE c.id_comunidade=? AND m.id_usuario=?');
    $s->execute([$community,$target]);$row=$s->fetch(PDO::FETCH_ASSOC);
    if (!$row)respond(false,['message'=>'Membro não encontrado.'],404);
    if ((int)$row['id_criador']===$target || $row['papel']==='dono')respond(false,['message'=>'O criador não pode ser expulso.'],403);
    if (!canModerateCommunity($pdo,$community,$actor))respond(false,['message'=>'Sem permissão para moderar membros.'],403);
    if ($row['papel']==='moderador' && (int)$row['id_criador']!==$actor && !isAdministrator())respond(false,['message'=>'Somente o criador pode remover um moderador.'],403);
}
/** Store paths are collected before deletion; files are removed only after DB operation succeeds. */
function cleanupDeletedPost(PDO $pdo,int $post): array {
    $paths=[];
    $s=$pdo->prepare('SELECT midia_url FROM social_posts WHERE id_post=?');$s->execute([$post]);$path=$s->fetchColumn();if($path)$paths[]=(string)$path;
    if(optionalSocialTableExists($pdo,'social_post_anexos')) {
        $cols=$pdo->query('SHOW COLUMNS FROM social_post_anexos')->fetchAll(PDO::FETCH_COLUMN);
        $pathColumn=in_array('ds_caminho',$cols,true)?'ds_caminho':(in_array('caminho',$cols,true)?'caminho':null);
        if($pathColumn){$s=$pdo->prepare("SELECT `$pathColumn` FROM social_post_anexos WHERE id_post=?");$s->execute([$post]);$paths=array_merge($paths,$s->fetchAll(PDO::FETCH_COLUMN));}
    }
    return array_values(array_unique(array_filter($paths)));
}
function destroyCommunity(PDO $pdo,int $community): void {
    $s=$pdo->prepare('SELECT imagem_capa FROM social_comunidades WHERE id_comunidade=?');$s->execute([$community]);$cover=$s->fetchColumn();
    if ($cover===false)respond(false,['message'=>'Comunidade não encontrada.'],404);
    $s=$pdo->prepare('SELECT id_post FROM social_posts WHERE id_comunidade=?');$s->execute([$community]);$ids=$s->fetchAll(PDO::FETCH_COLUMN);
    $paths=[];foreach($ids as $post)$paths=array_merge($paths,cleanupDeletedPost($pdo,(int)$post));
    $pdo->beginTransaction();
    // Clean auxiliary rows also on installations where attachment FK was not created.
    if(optionalSocialTableExists($pdo,'social_post_anexos')){$del=$pdo->prepare('DELETE FROM social_post_anexos WHERE id_post=?');foreach($ids as $post)$del->execute([(int)$post]);}
    if(optionalSocialTableExists($pdo,'social_post_leituras')){
        $delRead=$pdo->prepare('DELETE FROM social_post_leituras WHERE id_post=?');foreach($ids as $post)$delRead->execute([(int)$post]);
    }
    if(optionalSocialTableExists($pdo,'social_denuncias')){
        $pdo->prepare("DELETE FROM social_denuncias WHERE tipo_alvo='comunidade' AND id_alvo=?")->execute([$community]);
        $delReport=$pdo->prepare("DELETE FROM social_denuncias WHERE tipo_alvo='post' AND id_alvo=?");foreach($ids as $post)$delReport->execute([(int)$post]);
    }
    $del=$pdo->prepare('DELETE FROM social_comunidades WHERE id_comunidade=?');$del->execute([$community]);
    if(!$del->rowCount()){$pdo->rollBack();respond(false,['message'=>'Comunidade não encontrada.'],404);}
    $pdo->commit();
    if($cover)$paths[]=$cover;
    foreach(array_unique($paths) as $path)removeStoredUpload((string)$path);
}
function readablePost(PDO $pdo, int $post, int $uid): array
{
    $query = $pdo->prepare('SELECT p.id_post, p.id_usuario, p.id_comunidade, p.midia_url,
        c.id_criador, m.status AS membership
        FROM social_posts p LEFT JOIN social_comunidades c ON c.id_comunidade = p.id_comunidade
        LEFT JOIN social_comunidade_membros m ON m.id_comunidade = p.id_comunidade AND m.id_usuario = ?
        WHERE p.id_post = ?');
    $query->execute([$uid, $post]);
    $row = $query->fetch();
    if (!$row) {
        respond(false, ['message' => 'Publicação não encontrada.'], 404);
    }
    if ($row['id_comunidade'] !== null && $row['membership'] !== 'ativo') {
        respond(false, ['message' => 'Você precisa participar da comunidade para acessar esta publicação.'], 403);
    }
    requireWebContact($pdo, $uid, (int) $row['id_usuario']);
    return $row;
}
function communityImage(array $file):?string{try{$url=storeImageUpload($file,'social/communities');if($url)stageStoredUpload($url);return $url;}catch(RuntimeException $e){respond(false,['message'=>$e->getMessage()],422);}}
function cleanReportSource(string $source):?string{$source=trim(str_replace(["\r","\n"],'',$source));if($source===''||!str_starts_with($source,'/'))return null;return mb_substr($source,0,500);}
function reportSnapshot(PDO $pdo,string $type,int $target,int $uid):array{
    if($type==='post'){
        readablePost($pdo,$target,$uid);
        $s=$pdo->prepare("SELECT p.id_usuario,p.conteudo,p.midia_tipo,u.nm_usuario,c.nome comunidade_nome FROM social_posts p JOIN usuario u ON u.id_usuario=p.id_usuario LEFT JOIN social_comunidades c ON c.id_comunidade=p.id_comunidade WHERE p.id_post=?");$s->execute([$target]);$row=$s->fetch();if(!$row)respond(false,['message'=>'Publicação não encontrada.'],404);
        $summary=trim((string)$row['conteudo']);if($summary==='')$summary=!empty($row['midia_tipo'])?'Publicação com mídia.':'Publicação sem texto.';
        return ['owner'=>(int)$row['id_usuario'],'title'=>'Publicação de '.(string)$row['nm_usuario'].(!empty($row['comunidade_nome'])?' em '.(string)$row['comunidade_nome']:''),'summary'=>mb_substr($summary,0,1000)];
    }
    if($type==='comentario'){
        $s=$pdo->prepare("SELECT c.id_usuario,c.id_post,c.conteudo,u.nm_usuario FROM social_post_comentarios c JOIN usuario u ON u.id_usuario=c.id_usuario WHERE c.id_comentario=?");$s->execute([$target]);$row=$s->fetch();if(!$row)respond(false,['message'=>'Comentário não encontrado.'],404);readablePost($pdo,(int)$row['id_post'],$uid);
        return ['owner'=>(int)$row['id_usuario'],'title'=>'Comentário de '.(string)$row['nm_usuario'],'summary'=>mb_substr(trim((string)$row['conteudo']),0,1000)];
    }
    if($type==='usuario'){
        $s=$pdo->prepare('SELECT id_usuario,nm_usuario,social_handle FROM usuario WHERE id_usuario=?');$s->execute([$target]);$row=$s->fetch();if(!$row)respond(false,['message'=>'Usuário não encontrado.'],404);
        $handle=trim((string)($row['social_handle']??''));return ['owner'=>(int)$row['id_usuario'],'title'=>'Perfil de '.(string)$row['nm_usuario'].($handle!==''?' (@'.$handle.')':''),'summary'=>'Perfil de usuário do LibrasHub.'];
    }
    if($type==='comunidade'){
        $row = requireCommunityMembership($pdo, $target, $uid);
        return ['owner'=>(int)$row['id_criador'],'title'=>'Comunidade '.(string)$row['nome'],'summary'=>mb_substr(trim((string)$row['descricao']),0,1000)];
    }
    if($type==='local'){
        $s=$pdo->prepare("SELECT id_usuario_criador,nome,descricao,cidade,uf FROM locais WHERE id_local=? AND status='aprovado'");$s->execute([$target]);$row=$s->fetch();if(!$row)respond(false,['message'=>'Local não encontrado.'],404);
        $summary=trim((string)$row['descricao']);if($summary==='')$summary='Local em '.(string)$row['cidade'].' - '.(string)$row['uf'].'.';
        return ['owner'=>(int)$row['id_usuario_criador'],'title'=>'Local '.(string)$row['nome'],'summary'=>mb_substr($summary,0,1000)];
    }
    respond(false,['message'=>'Tipo de denúncia inválido.'],422);
}
/** Resolve a imagem atual do conteúdo, sem aceitar URLs enviadas no formulário. */
function reportImage(PDO $pdo, string $type, int $id): ?string
{
    $query = match ($type) {
        'post' => "SELECT midia_url FROM social_posts WHERE id_post=? AND midia_tipo='imagem'",
        'usuario' => 'SELECT foto_perfil FROM usuario WHERE id_usuario=?',
        'comunidade' => 'SELECT imagem_capa FROM social_comunidades WHERE id_comunidade=?',
        'local' => 'SELECT imagem_principal FROM locais WHERE id_local=?',
        default => null,
    };
    if ($query === null) return null;
    $statement = $pdo->prepare($query);
    $statement->execute([$id]);
    $path = $statement->fetchColumn();
    if (!is_string($path) || !preg_match('~\A(?:\.\./)?static/uploads/(?:[a-z0-9_-]+/)*[a-z0-9_.-]+\.(?:jpe?g|png|gif|webp)\z~i', $path)
        || str_contains(substr($path, 3), '..')) return null;
    return '../' . preg_replace('~^\.\./~', '', $path);
}
function reportTargetUrl(PDO $pdo, array $row, int $viewer): string
{
    $id = (int) ($row['id_alvo'] ?? 0);
    $type = $row['tipo_alvo'] ?? '';
    if (in_array($type, ['comunidade', 'post', 'comentario'], true)) {
        $targetQuery = match ($type) {
            'comunidade' => 'SELECT id_comunidade FROM social_comunidades WHERE id_comunidade = ?',
            'post' => 'SELECT id_comunidade FROM social_posts WHERE id_post = ?',
            'comentario' => 'SELECT p.id_comunidade FROM social_post_comentarios c JOIN social_posts p USING (id_post) WHERE c.id_comentario = ?',
        };
        $target = $pdo->prepare($targetQuery);
        $target->execute([$id]);
        $community = $target->fetchColumn();
        if ($community === false) return '';
        if ($community !== null) {
            $membership = $pdo->prepare("SELECT 1 FROM social_comunidade_membros
                WHERE id_comunidade = ? AND id_usuario = ? AND status = 'ativo'");
            $membership->execute([$community, $viewer]);
            if (!$membership->fetchColumn()) return '';
        }
    }
    return match ($row['tipo_alvo'] ?? '') {
        'post' => 'social.php?post=' . $id . '#post-' . $id,
        'comentario' => commentReportTarget($pdo, $id),
        'usuario' => 'perfil.php?id=' . $id,
        'comunidade' => 'chats.php?tab=communities&community=' . $id,
        'local' => 'locais.php?local=' . $id,
        default => '',
    };
}
function commentReportTarget(PDO $pdo, int $id): string
{
    $query = $pdo->prepare('SELECT id_post FROM social_post_comentarios WHERE id_comentario=?');
    $query->execute([$id]);
    $postId = (int) $query->fetchColumn();
    return $postId ? 'social.php?post=' . $postId . '&comentario=' . $id . '#post-' . $postId : '';
}
$action=(string)($_GET['action']??$_POST['action']??'overview');
try{
require_once __DIR__ . '/../configs/social_activity.php';
handleSocialActivity($pdo, $uid, $action);

if(in_array($action,['add_comment','post'],true))requirePermission($pdo,$uid,'publicar');
if ($action === 'post_detail') {
    $post = (int) ($_GET['post'] ?? 0);
    readablePost($pdo, $post, $uid);
    $query = $pdo->prepare("SELECT p.*, u.nm_usuario, u.foto_perfil, u.is_community_user,
        c.nome AS comunidade_nome,
        (SELECT COUNT(*) FROM social_post_curtidas WHERE id_post=p.id_post) AS total_curtidas,
        (SELECT COUNT(*) FROM social_post_comentarios WHERE id_post=p.id_post) AS total_comentarios,
        EXISTS(SELECT 1 FROM social_post_curtidas WHERE id_post=p.id_post AND id_usuario=?) AS curtiu
        FROM social_posts p JOIN usuario u ON u.id_usuario=p.id_usuario
        LEFT JOIN social_comunidades c ON c.id_comunidade=p.id_comunidade WHERE p.id_post=?");
    $query->execute([$uid, $post]);
    respond(true, ['posts' => $query->fetchAll(), 'has_more' => false]);
}
if($action==='feed_public'){$before=(int)($_GET['before']??0);$where='p.id_comunidade IS NULL';$params=[$uid];if($before>0){$where.=' AND p.id_post<?';$params[]=$before;}$s=$pdo->prepare("SELECT p.*,u.nm_usuario,u.foto_perfil,u.is_community_user,(SELECT COUNT(*) FROM social_post_curtidas l WHERE l.id_post=p.id_post) total_curtidas,(SELECT COUNT(*) FROM social_post_comentarios c WHERE c.id_post=p.id_post) total_comentarios,EXISTS(SELECT 1 FROM social_post_curtidas ml WHERE ml.id_post=p.id_post AND ml.id_usuario=?) curtiu FROM social_posts p JOIN usuario u ON u.id_usuario=p.id_usuario WHERE $where ORDER BY p.id_post DESC LIMIT 13");$s->execute($params);$posts=$s->fetchAll();$hasMore=count($posts)>12;if($hasMore)array_pop($posts);respond(true,['posts'=>$posts,'has_more'=>$hasMore]);}
if($action==='feed_unified'){
    $before=(int)($_GET['before']??0);
    $where="(
        (p.id_comunidade IS NULL AND (
            p.id_usuario=? OR
            EXISTS(SELECT 1 FROM social_seguidores sf WHERE sf.id_seguidor=? AND sf.id_seguido=p.id_usuario)
        ))
        OR
        (p.id_comunidade IS NOT NULL AND EXISTS(
            SELECT 1 FROM social_comunidade_membros sm
            WHERE sm.id_comunidade=p.id_comunidade AND sm.id_usuario=? AND sm.status='ativo'
        ))
    )";
    $params=[$uid,$uid,$uid,$uid];
    if($before>0){$where.=' AND p.id_post<?';$params[]=$before;}
    $s=$pdo->prepare("SELECT p.*,u.nm_usuario,u.foto_perfil,u.is_community_user,c.nome comunidade_nome,am.papel papel_comunidade,
        (SELECT COUNT(*) FROM social_post_curtidas l WHERE l.id_post=p.id_post) total_curtidas,
        (SELECT COUNT(*) FROM social_post_comentarios pc WHERE pc.id_post=p.id_post) total_comentarios,
        EXISTS(SELECT 1 FROM social_post_curtidas ml WHERE ml.id_post=p.id_post AND ml.id_usuario=?) curtiu
        FROM social_posts p
        JOIN usuario u ON u.id_usuario=p.id_usuario
        LEFT JOIN social_comunidades c ON c.id_comunidade=p.id_comunidade
        LEFT JOIN social_comunidade_membros am ON am.id_comunidade=p.id_comunidade AND am.id_usuario=p.id_usuario AND am.status='ativo'
        WHERE $where
        ORDER BY p.id_post DESC LIMIT 13");
    $s->execute($params);
    $posts=$s->fetchAll();$hasMore=count($posts)>12;if($hasMore)array_pop($posts);
    respond(true,['posts'=>$posts,'has_more'=>$hasMore]);
}
if($action==='create_public_post'){$d=$_POST;requireCsrf($d);requirePermission($pdo,$uid,'publicar');$text=mb_substr(trim((string)($d['text']??'')),0,4000);$id=persistSharedPost($pdo,$uid,null,$text,$_FILES['media']??[]);respond(true,['id'=>$id,'message'=>'Publicação criada.']);}
if($action==='edit_post'){$d=input();requireCsrf($d);$post=(int)($d['post']??0);readablePost($pdo,$post,$uid);$text=mb_substr(trim((string)($d['text']??'')),0,4000);$s=$pdo->prepare('SELECT midia_url FROM social_posts WHERE id_post=? AND id_usuario=?');$s->execute([$post,$uid]);$media=$s->fetchColumn();if($media===false)respond(false,['message'=>'Publicação não encontrada ou sem permissão para editar.'],404);if($text===''&&empty($media))respond(false,['message'=>'O texto não pode ficar vazio.'],422);$pdo->prepare('UPDATE social_posts SET conteudo=?,editado_em=CURRENT_TIMESTAMP WHERE id_post=? AND id_usuario=?')->execute([$text,$post,$uid]);respond(true,['text'=>$text,'message'=>'Publicação atualizada.']);}
if($action==='toggle_like'){$d=input();requireCsrf($d);$post=(int)($d['post']??0);readablePost($pdo,$post,$uid);if(array_key_exists('active',$d)&&!is_bool($d['active']))respond(false,['message'=>'Estado inválido.'],422);$pdo->beginTransaction();lockSocialUser($pdo,$uid);$exists=$pdo->prepare('SELECT 1 FROM social_post_curtidas WHERE id_post=? AND id_usuario=?');$exists->execute([$post,$uid]);$current=(bool)$exists->fetchColumn();$desired=$d['active']??!$current;if(!$desired){$pdo->prepare('DELETE FROM social_post_curtidas WHERE id_post=? AND id_usuario=?')->execute([$post,$uid]);$liked=false;}else{$pdo->prepare('INSERT IGNORE INTO social_post_curtidas(id_post,id_usuario) VALUES(?,?)')->execute([$post,$uid]);$liked=true;}$count=$pdo->prepare('SELECT COUNT(*) FROM social_post_curtidas WHERE id_post=?');$count->execute([$post]);$pdo->commit();respond(true,['liked'=>$liked,'count'=>(int)$count->fetchColumn()]);}
if($action==='comments'){$post=(int)($_GET['post']??0);readablePost($pdo,$post,$uid);$s=$pdo->prepare('SELECT c.id_comentario,c.id_comentario_pai,c.conteudo,c.criado_em,u.id_usuario,u.nm_usuario,u.foto_perfil,u.is_community_user,cm.papel papel_comunidade,(SELECT COUNT(*) FROM social_comentario_curtidas cl WHERE cl.id_comentario=c.id_comentario) total_curtidas,EXISTS(SELECT 1 FROM social_comentario_curtidas ml WHERE ml.id_comentario=c.id_comentario AND ml.id_usuario=?) curtiu FROM social_post_comentarios c JOIN usuario u ON u.id_usuario=c.id_usuario JOIN social_posts p ON p.id_post=c.id_post LEFT JOIN social_comunidade_membros cm ON cm.id_comunidade=p.id_comunidade AND cm.id_usuario=c.id_usuario AND cm.status=\'ativo\' WHERE c.id_post=? ORDER BY c.id_comentario LIMIT 300');$s->execute([$uid,$post]);respond(true,['comments'=>$s->fetchAll()]);}
if($action==='add_comment'){$d=input();requireCsrf($d);$post=(int)($d['post']??0);readablePost($pdo,$post,$uid);$parent=(int)($d['parent']??0);$text=mb_substr(trim((string)($d['text']??'')),0,1200);if(mb_strlen($text)<1)respond(false,['message'=>'Escreva um comentário.'],422);if($parent>0){$check=$pdo->prepare('SELECT 1 FROM social_post_comentarios WHERE id_comentario=? AND id_post=?');$check->execute([$parent,$post]);if(!$check->fetchColumn())respond(false,['message'=>'O comentário respondido não está mais disponível.'],422);}else{$parent=null;}$s=$pdo->prepare('INSERT INTO social_post_comentarios(id_post,id_usuario,id_comentario_pai,conteudo) VALUES(?,?,?,?)');$s->execute([$post,$uid,$parent,$text]);respond(true,['id'=>(int)$pdo->lastInsertId(),'message'=>'Comentário publicado.']);}
if($action==='toggle_comment_like'){$d=input();requireCsrf($d);$comment=(int)($d['comment']??0);$post=(int)($d['post']??0);readablePost($pdo,$post,$uid);$valid=$pdo->prepare('SELECT 1 FROM social_post_comentarios WHERE id_comentario=? AND id_post=?');$valid->execute([$comment,$post]);if(!$valid->fetchColumn())respond(false,['message'=>'Comentário não encontrado.'],404);if(array_key_exists('active',$d)&&!is_bool($d['active']))respond(false,['message'=>'Estado inválido.'],422);$pdo->beginTransaction();lockSocialUser($pdo,$uid);$exists=$pdo->prepare('SELECT 1 FROM social_comentario_curtidas WHERE id_comentario=? AND id_usuario=?');$exists->execute([$comment,$uid]);$current=(bool)$exists->fetchColumn();$desired=$d['active']??!$current;if(!$desired){$pdo->prepare('DELETE FROM social_comentario_curtidas WHERE id_comentario=? AND id_usuario=?')->execute([$comment,$uid]);$liked=false;}else{$pdo->prepare('INSERT IGNORE INTO social_comentario_curtidas(id_comentario,id_usuario) VALUES(?,?)')->execute([$comment,$uid]);$liked=true;}$count=$pdo->prepare('SELECT COUNT(*) FROM social_comentario_curtidas WHERE id_comentario=?');$count->execute([$comment]);$pdo->commit();respond(true,['liked'=>$liked,'count'=>(int)$count->fetchColumn()]);}
if($action==='overview'){
    $query = $pdo->prepare("SELECT c.id_comunidade, c.nome, c.imagem_capa, c.privada,
        (SELECT COUNT(*) FROM social_comunidade_membros m
            WHERE m.id_comunidade=c.id_comunidade AND m.status='ativo') AS membros
        FROM social_comunidades c
        JOIN social_comunidade_membros v ON v.id_comunidade=c.id_comunidade
        WHERE v.id_usuario=? AND v.status='ativo' ORDER BY c.criado_em DESC");
    $query->execute([$uid]);
    $com = $query->fetchAll();
    $s=$pdo->prepare("SELECT c.*,COALESCE(l.nome,c.nome,(SELECT u2.nm_usuario FROM social_chat_membros om JOIN usuario u2 ON u2.id_usuario=om.id_usuario WHERE om.id_chat=c.id_chat AND om.id_usuario<>cm.id_usuario LIMIT 1)) titulo,(SELECT u2.foto_perfil FROM social_chat_membros om JOIN usuario u2 ON u2.id_usuario=om.id_usuario WHERE om.id_chat=c.id_chat AND om.id_usuario<>cm.id_usuario LIMIT 1) foto_perfil,(SELECT MAX(m.criado_em) FROM social_mensagens m WHERE m.id_chat=c.id_chat) ultima_mensagem FROM social_chats c JOIN social_chat_membros cm ON cm.id_chat=c.id_chat AND cm.id_usuario=? LEFT JOIN locais l ON l.id_local=c.id_local ORDER BY ultima_mensagem DESC,c.criado_em DESC");$s->execute([$uid]);respond(true,['communities'=>$com,'chats'=>$s->fetchAll(),'canCreateCommunity'=>canCreate($pdo,$uid)]);}
if($action==='search'){$q=trim((string)($_GET['q']??''));$handle=ltrim($q,'@');if(mb_strlen($handle)<2&&!ctype_digit($handle))respond(true,['communities'=>[],'users'=>[]]);if(str_starts_with($q,'@')){$s=$pdo->prepare('SELECT id_usuario,nm_usuario,social_handle,foto_perfil,is_community_user FROM usuario WHERE id_usuario<>? AND social_handle=? LIMIT 1');$s->execute([$uid,$handle]);respond(true,['communities'=>[],'users'=>$s->fetchAll()]);}$like='%'.mb_substr($handle,0,60).'%';$communityLike='%'.mb_substr($q,0,60).'%';$s=$pdo->prepare('SELECT c.id_comunidade,c.nome,c.privada,COALESCE(m.status,\'\') AS status
            FROM social_comunidades c LEFT JOIN social_comunidade_membros m
              ON m.id_comunidade=c.id_comunidade AND m.id_usuario=?
            WHERE c.nome LIKE ? AND (m.status=\'ativo\' OR (c.privada=0 AND m.id_usuario IS NULL))
            ORDER BY c.nome LIMIT 12');$s->execute([$uid,$communityLike]);$c=$s->fetchAll();$numericId=ctype_digit($handle)?(int)$handle:0;$s=$pdo->prepare('SELECT id_usuario,nm_usuario,social_handle,foto_perfil,is_community_user FROM usuario WHERE id_usuario<>? AND (id_usuario=? OR nm_usuario LIKE ? OR social_handle LIKE ?) ORDER BY (id_usuario=?) DESC,(social_handle=?) DESC,nm_usuario LIMIT 12');$s->execute([$uid,$numericId,$like,$like,$numericId,$handle]);respond(true,['communities'=>$c,'users'=>$s->fetchAll()]);}
if($action==='follow_status'){$user=(int)($_GET['user']??0);$s=$pdo->prepare('SELECT u.id_usuario,(SELECT COUNT(*) FROM social_seguidores f WHERE f.id_seguido=u.id_usuario) seguidores,(SELECT COUNT(*) FROM social_seguidores f WHERE f.id_seguidor=u.id_usuario) seguindo,EXISTS(SELECT 1 FROM social_seguidores f WHERE f.id_seguidor=? AND f.id_seguido=u.id_usuario) seguindo_usuario FROM usuario u WHERE u.id_usuario=?');$s->execute([$uid,$user]);$status=$s->fetch();if(!$status)respond(false,['message'=>'Usuário não encontrado.'],404);respond(true,['status'=>$status]);}
if($action==='toggle_follow'){$d=input();requireCsrf($d);$user=(int)($d['user']??0);if($user<1||$user===$uid)respond(false,['message'=>'Não é possível seguir esta conta.'],422);requireWebContact($pdo,$uid,$user);$existsUser=$pdo->prepare('SELECT 1 FROM usuario WHERE id_usuario=?');$existsUser->execute([$user]);if(!$existsUser->fetchColumn())respond(false,['message'=>'Usuário não encontrado.'],404);if(array_key_exists('active',$d)&&!is_bool($d['active']))respond(false,['message'=>'Estado inválido.'],422);$pdo->beginTransaction();lockSocialUser($pdo,$uid);$exists=$pdo->prepare('SELECT 1 FROM social_seguidores WHERE id_seguidor=? AND id_seguido=?');$exists->execute([$uid,$user]);$current=(bool)$exists->fetchColumn();$desired=$d['active']??!$current;if(!$desired){$pdo->prepare('DELETE FROM social_seguidores WHERE id_seguidor=? AND id_seguido=?')->execute([$uid,$user]);$following=false;}else{$pdo->prepare('INSERT IGNORE INTO social_seguidores(id_seguidor,id_seguido) VALUES(?,?)')->execute([$uid,$user]);$following=true;}$count=$pdo->prepare('SELECT COUNT(*) FROM social_seguidores WHERE id_seguido=?');$count->execute([$user]);$pdo->commit();respond(true,['following'=>$following,'followers'=>(int)$count->fetchColumn(),'message'=>$following?'Você começou a seguir este usuário.':'Você deixou de seguir este usuário.']);}
if($action==='create_community'){$d=input();requireCsrf($d);if(!canCreate($pdo,$uid))respond(false,['message'=>'Apenas usuários comunitários e administradores podem criar comunidades.'],403);$name=trim((string)($d['name']??''));$desc=trim((string)($d['description']??''));if(mb_strlen($name)<3||mb_strlen($name)>100||mb_strlen($desc)<10||mb_strlen($desc)>500)respond(false,['message'=>'Informe nome e descrição válidos.'],422);$image=communityImage($_FILES['image']??[]);$slug=preg_replace('/[^a-z0-9]+/','-',strtolower(iconv('UTF-8','ASCII//TRANSLIT',$name)?:$name)).'-'.bin2hex(random_bytes(3));$pdo->beginTransaction();$s=$pdo->prepare('INSERT INTO social_comunidades(id_criador,nome,slug,descricao,imagem_capa,privada) VALUES(?,?,?,?,?,?)');$s->execute([$uid,$name,$slug,$desc,$image,(int) !empty($d['private'])]);$id=(int)$pdo->lastInsertId();/* O criador sempre nasce como dono aprovado, inclusive em comunidades privadas. */$pdo->prepare("INSERT INTO social_comunidade_membros(id_comunidade,id_usuario,papel,status,entrou_em) VALUES(?,?,'dono','ativo',CURRENT_TIMESTAMP)")->execute([$id,$uid]);$pdo->commit();commitStoredUploads();respond(true,['id'=>$id,'message'=>'Comunidade criada.']);}
if ($action === 'join_community') {
    $data = input();
    requireCsrf($data);
    $id = filter_var($data['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) respond(false, ['message' => 'Comunidade inválida.'], 422);

    // Reenvios preservam papéis e estados definidos pela moderação.
    $statement = $pdo->prepare(
        "INSERT INTO social_comunidade_membros (id_comunidade, id_usuario, papel, status)
         SELECT id_comunidade, ?, IF(id_criador = ?, 'dono', 'membro'),
                IF(id_criador = ? OR privada = 0, 'ativo', 'pendente')
           FROM social_comunidades WHERE id_comunidade = ?
         ON DUPLICATE KEY UPDATE id_usuario = social_comunidade_membros.id_usuario"
    );
    $statement->execute([$uid, $uid, $uid, $id]);
    $statement = $pdo->prepare(
        'SELECT status FROM social_comunidade_membros WHERE id_comunidade = ? AND id_usuario = ?'
    );
    $statement->execute([$id, $uid]);
    $status = $statement->fetchColumn();
    if ($status === false) respond(false, ['message' => 'Comunidade não encontrada.'], 404);
    if ($status === 'bloqueado') {
        respond(false, ['status' => $status, 'message' => 'Seu acesso à comunidade está bloqueado.'], 403);
    }
    respond(true, ['status' => $status, 'message' => $status === 'pendente'
        ? 'Solicitação aguardando aprovação.' : 'Você participa da comunidade.']);
}

if ($action === 'start_private') {
    $data = input();
    requireCsrf($data);
    $other = filter_var($data['user'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($other === false || $other === $uid) respond(false, ['message' => 'Usuário inválido.'], 422);

    requireWebContact($pdo, $uid, $other);

    // Ambas as direções do mesmo par adquirem os bloqueios na mesma ordem.
    $pdo->beginTransaction();
    lockSocialUser($pdo, min($uid, $other));
    lockSocialUser($pdo, max($uid, $other));
    $statement = $pdo->prepare(
        "SELECT c.id_chat FROM social_chats c
         JOIN social_chat_membros a ON a.id_chat = c.id_chat AND a.id_usuario = ?
         JOIN social_chat_membros b ON b.id_chat = c.id_chat AND b.id_usuario = ?
         WHERE c.tipo = 'privado' ORDER BY c.id_chat LIMIT 1"
    );
    $statement->execute([$uid, $other]);
    $id = (int) $statement->fetchColumn();
    if (!$id) {
        $pdo->prepare("INSERT INTO social_chats (tipo, id_criador) VALUES ('privado', ?)")->execute([$uid]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO social_chat_membros (id_chat, id_usuario) VALUES (?, ?), (?, ?)')
            ->execute([$id, $uid, $id, $other]);
    }
    $pdo->commit();
    respond(true, ['id' => $id]);
}

if ($action === 'feed') {
    $id = (int) ($_GET['community'] ?? 0);
    $community = requireCommunityMembership($pdo, $id, $uid);
    $canManage = (int) $community['id_criador'] === $uid;
    $role = $canManage ? 'dono' : ($community['papel'] === 'moderador' ? 'moderador' : 'membro');
    $s=$pdo->prepare("SELECT recent.* FROM (SELECT p.*,u.nm_usuario,u.foto_perfil,u.is_community_user,am.papel papel_comunidade,(SELECT COUNT(*) FROM social_post_curtidas l WHERE l.id_post=p.id_post) total_curtidas,(SELECT COUNT(*) FROM social_post_comentarios c WHERE c.id_post=p.id_post) total_comentarios,EXISTS(SELECT 1 FROM social_post_curtidas ml WHERE ml.id_post=p.id_post AND ml.id_usuario=?) curtiu FROM social_posts p JOIN usuario u ON u.id_usuario=p.id_usuario LEFT JOIN social_comunidade_membros am ON am.id_comunidade=p.id_comunidade AND am.id_usuario=p.id_usuario AND am.status='ativo' WHERE p.id_comunidade=? ORDER BY p.id_post DESC LIMIT 100) recent ORDER BY recent.id_post DESC");$s->execute([$uid,$id]);respond(true,['community'=>$community,'posts'=>$s->fetchAll(),'role'=>$role,'canManage'=>$canManage,'canModerate'=>canModerateCommunity($pdo,$id,$uid)]);
}
if ($action === 'delete_community_post') {
    $data = input();
    requireCsrf($data);
    $post = (int) ($data['post'] ?? 0);
    $row = readablePost($pdo, $post, $uid);
    if ($row['id_comunidade'] === null) {
        respond(false, ['message' => 'Publicação da comunidade não encontrada.'], 404);
    }
    if ((int)$row['id_usuario']!==$uid && !canModerateCommunity($pdo,(int)$row['id_comunidade'],$uid)) respond(false,['message'=>'Sem permissão para excluir a publicação.'],403);
    $paths=cleanupDeletedPost($pdo,$post);
    $pdo->beginTransaction();
    if(optionalSocialTableExists($pdo,'social_post_anexos'))$pdo->prepare('DELETE FROM social_post_anexos WHERE id_post=?')->execute([$post]);
    if(optionalSocialTableExists($pdo,'social_post_leituras'))$pdo->prepare('DELETE FROM social_post_leituras WHERE id_post=?')->execute([$post]);
    $pdo->prepare('DELETE FROM social_posts WHERE id_post=?')->execute([$post]);$pdo->commit();foreach($paths as $path)removeStoredUpload($path);respond(true,['message'=>'Publicação excluída.']);
}
if($action==='post'){$d=$_POST;requireCsrf($d);$id=(int)($d['community']??0);$text=mb_substr(trim((string)($d['text']??'')),0,4000);$s=$pdo->prepare("SELECT EXISTS(SELECT 1 FROM social_comunidade_membros m WHERE m.id_comunidade=c.id_comunidade AND m.id_usuario=? AND m.status='ativo') membro FROM social_comunidades c WHERE c.id_comunidade=?");$s->execute([$uid,$id]);$community=$s->fetch();if(!$community||!$community['membro'])respond(false,['message'=>'Entre na comunidade para publicar.'],403);$postId=persistSharedPost($pdo,$uid,$id,$text,$_FILES['media']??[]);respond(true,['id'=>$postId,'message'=>'Publicado.']);}
if($action==='messages'){$chat=(int)($_GET['chat']??0);member($pdo,$chat,$uid);$after=(int)($_GET['after']??0);$fields="m.*,u.nm_usuario,u.foto_perfil,rm.texto resposta_texto,rm.tipo_anexo resposta_tipo_anexo,ru.nm_usuario resposta_autor";$joins=' JOIN usuario u ON u.id_usuario=m.id_usuario LEFT JOIN social_mensagens rm ON rm.id_mensagem=m.id_mensagem_resposta LEFT JOIN usuario ru ON ru.id_usuario=rm.id_usuario ';if($after>0){$s=$pdo->prepare("SELECT $fields FROM social_mensagens m $joins WHERE m.id_chat=? AND m.id_mensagem>? ORDER BY m.id_mensagem LIMIT 100");$s->execute([$chat,$after]);}else{$s=$pdo->prepare("SELECT recent.* FROM (SELECT $fields FROM social_mensagens m $joins WHERE m.id_chat=? ORDER BY m.id_mensagem DESC LIMIT 100) recent ORDER BY recent.id_mensagem");$s->execute([$chat]);}respond(true,['messages'=>$s->fetchAll()]);}
if($action==='send'){$d=$_POST;requireCsrf($d);$chat=(int)($d['chat']??0);member($pdo,$chat,$uid);$text=mb_substr(trim((string)($d['text']??'')),0,4000);$reply=(int)($d['reply_to']??0);if($reply>0){/* A resposta só pode citar uma mensagem do mesmo chat. */$parent=$pdo->prepare('SELECT id_mensagem FROM social_mensagens WHERE id_mensagem=? AND id_chat=?');$parent->execute([$reply,$chat]);if(!$parent->fetchColumn())respond(false,['message'=>'A mensagem respondida não está mais disponível.'],422);}else{$reply=null;}$kind=in_array(($d['kind']??''),['imagem','sticker'],true)?$d['kind']:'nenhum';[$url,$mime,$size]=uploadMedia($_FILES['media']??[],$kind==='sticker'?'sticker':'imagem');if($text===''&&!$url)respond(false,['message'=>'Digite uma mensagem ou envie uma mídia.'],422);$s=$pdo->prepare('INSERT INTO social_mensagens(id_chat,id_usuario,id_mensagem_resposta,texto,tipo_anexo,anexo_url,mime_type,tamanho_bytes) VALUES(?,?,?,?,?,?,?,?)');$s->execute([$chat,$uid,$reply,$text,$url?($kind==='sticker'?'sticker':'imagem'):'nenhum',$url,$mime,$size]);commitStoredUploads();respond(true,['id'=>(int)$pdo->lastInsertId()]);}
if($action==='edit_message'){$d=input();requireCsrf($d);$message=(int)($d['message']??0);$text=mb_substr(trim((string)($d['text']??'')),0,4000);$s=$pdo->prepare('SELECT id_chat,anexo_url FROM social_mensagens WHERE id_mensagem=? AND id_usuario=?');$s->execute([$message,$uid]);$row=$s->fetch();if(!$row)respond(false,['message'=>'Mensagem não encontrada ou sem permissão para editar.'],404);member($pdo,(int)$row['id_chat'],$uid);if($text===''&&empty($row['anexo_url']))respond(false,['message'=>'O texto não pode ficar vazio.'],422);$pdo->prepare('UPDATE social_mensagens SET texto=?,editado_em=CURRENT_TIMESTAMP WHERE id_mensagem=? AND id_usuario=?')->execute([$text,$message,$uid]);respond(true,['text'=>$text,'message'=>'Mensagem atualizada.']);}
if($action==='community_members'){$id=(int)($_GET['community']??0);if(!canModerateCommunity($pdo,$id,$uid))respond(false,['message'=>'Sem permissão para moderar membros.'],403);$s=$pdo->prepare("SELECT m.id_usuario,m.papel,m.status,m.entrou_em,u.nm_usuario,u.social_handle,u.foto_perfil FROM social_comunidade_membros m JOIN usuario u ON u.id_usuario=m.id_usuario WHERE m.id_comunidade=? ORDER BY FIELD(m.status,'pendente','ativo','bloqueado'),FIELD(m.papel,'dono','moderador','membro'),u.nm_usuario");$s->execute([$id]);respond(true,['members'=>$s->fetchAll(),'role'=>(int)$uid===(int)($pdo->query('SELECT id_criador FROM social_comunidades WHERE id_comunidade='.(int)$id)->fetchColumn())?'dono':'moderador']);}
if($action==='update_community'){$d=$_POST;requireCsrf($d);$id=(int)($d['community']??0);$current=managedCommunity($pdo,$id,$uid);$name=trim((string)($d['name']??''));$description=trim((string)($d['description']??''));if(mb_strlen($name)<3||mb_strlen($name)>100||mb_strlen($description)<10||mb_strlen($description)>500)respond(false,['message'=>'Informe nome e descrição válidos.'],422);$image=communityImage($_FILES['image']??[]);$s=$pdo->prepare('UPDATE social_comunidades SET nome=?,descricao=?,privada=?,imagem_capa=COALESCE(?,imagem_capa) WHERE id_comunidade=?');$s->execute([$name,$description,(int) !empty($d['private']),$image,$id]);commitStoredUploads();if($image)removeStoredUpload((string)($current['imagem_capa']??''));respond(true,['message'=>'Comunidade atualizada.','image'=>$image?:$current['imagem_capa']]);}
if($action==='community_member_search'){$id=(int)($_GET['community']??0);managedCommunity($pdo,$id,$uid);$q=trim((string)($_GET['q']??''));if(mb_strlen($q)<2&&!ctype_digit($q))respond(true,['users'=>[]]);$clean=ltrim($q,'@');$like='%'.mb_substr($clean,0,80).'%';$numericId=ctype_digit($clean)?(int)$clean:0;$s=$pdo->prepare("SELECT u.id_usuario,u.nm_usuario,u.social_handle,u.foto_perfil FROM usuario u WHERE u.id_usuario<>? AND (u.id_usuario=? OR u.nm_usuario LIKE ? OR u.social_handle LIKE ?) AND NOT EXISTS(SELECT 1 FROM social_comunidade_membros m WHERE m.id_comunidade=? AND m.id_usuario=u.id_usuario AND m.status='ativo') ORDER BY (u.id_usuario=?) DESC,(u.social_handle=?) DESC,u.nm_usuario LIMIT 10");$s->execute([$uid,$numericId,$like,$like,$id,$numericId,$clean]);respond(true,['users'=>$s->fetchAll()]);}
if($action==='add_community_member'){$d=input();requireCsrf($d);$id=(int)($d['community']??0);managedCommunity($pdo,$id,$uid);$memberId=(int)($d['user']??0);$query=ltrim(trim((string)($d['query']??$d['handle']??'')),'@');if($memberId<1&&$query!==''){$numericId=ctype_digit($query)?(int)$query:0;$s=$pdo->prepare('SELECT id_usuario FROM usuario WHERE id_usuario=? OR social_handle=? OR nm_usuario=? ORDER BY (id_usuario=?) DESC,(social_handle=?) DESC LIMIT 1');$s->execute([$numericId,$query,$query,$numericId,$query]);$memberId=(int)$s->fetchColumn();}if($memberId<1)respond(false,['message'=>'Pesquise e selecione um usuário pelo nome, @ID ou número.'],422);$exists=$pdo->prepare('SELECT 1 FROM usuario WHERE id_usuario=?');$exists->execute([$memberId]);if(!$exists->fetchColumn())respond(false,['message'=>'Usuário não encontrado.'],404);$pdo->prepare("INSERT INTO social_comunidade_membros(id_comunidade,id_usuario,papel,status) VALUES(?,?,'membro','ativo') ON DUPLICATE KEY UPDATE status='ativo'")->execute([$id,$memberId]);respond(true,['message'=>'Membro adicionado.']);}
if($action==='approve_community_member'){$d=input();requireCsrf($d);$id=(int)($d['community']??0);$memberId=(int)($d['user']??0);managedCommunity($pdo,$id,$uid);$s=$pdo->prepare("UPDATE social_comunidade_membros SET status='ativo' WHERE id_comunidade=? AND id_usuario=? AND status='pendente' AND papel<>'dono'");$s->execute([$id,$memberId]);if(!$s->rowCount())respond(false,['message'=>'Solicitação não encontrada.'],404);respond(true,['message'=>'Membro aprovado.']);}
if($action==='reject_community_member'){$d=input();requireCsrf($d);$id=(int)($d['community']??0);$memberId=(int)($d['user']??0);managedCommunity($pdo,$id,$uid);$s=$pdo->prepare("DELETE FROM social_comunidade_membros WHERE id_comunidade=? AND id_usuario=? AND status='pendente' AND papel<>'dono'");$s->execute([$id,$memberId]);if(!$s->rowCount())respond(false,['message'=>'Solicitação não encontrada ou já processada.'],404);respond(true,['message'=>'Solicitação recusada.']);}
if($action==='set_community_role'){$d=input();requireCsrf($d);$id=(int)($d['community']??0);$memberId=(int)($d['user']??0);$role=(string)($d['role']??'membro');$community=managedCommunity($pdo,$id,$uid);if(!in_array($role,['membro','moderador'],true))respond(false,['message'=>'Cargo inválido.'],422);if($memberId===(int)$community['id_criador'])respond(false,['message'=>'O cargo do dono não pode ser alterado.'],422);$s=$pdo->prepare("UPDATE social_comunidade_membros SET papel=? WHERE id_comunidade=? AND id_usuario=? AND status='ativo' AND papel<>'dono'");$s->execute([$role,$id,$memberId]);if(!$s->rowCount())respond(false,['message'=>'Membro não encontrado ou cargo já aplicado.'],404);respond(true,['message'=>$role==='moderador'?'Moderador definido.':'Cargo de moderador removido.']);}
if($action==='remove_community_member'){$d=input();requireCsrf($d);$id=(int)($d['community']??0);$memberId=(int)($d['user']??0);assertCanRemoveCommunityMember($pdo,$id,$uid,$memberId);$s=$pdo->prepare("DELETE FROM social_comunidade_membros WHERE id_comunidade=? AND id_usuario=? AND papel<>'dono'");$s->execute([$id,$memberId]);if(!$s->rowCount())respond(false,['message'=>'Membro não encontrado.'],404);respond(true,['message'=>'Membro expulso da comunidade.']);}
if($action==='delete_community'){
    $d=input();requireCsrf($d);$id=(int)($d['community']??0);
    if($id<1)respond(false,['message'=>'Comunidade inválida.'],422);
    if(isAdministrator())requireAdministrator();else managedCommunity($pdo,$id,$uid);
    destroyCommunity($pdo,$id);
    respond(true,['message'=>'Comunidade excluída permanentemente.']);
}
if($action==='admin_content_search'){
    requireAdministrator();apiMethod('GET');
    $type=(string)($_GET['type']??'');$q=mb_substr(trim((string)($_GET['q']??'')),0,80);
    if(!in_array($type,['post','comment','place','review','community','user'],true))respond(false,['message'=>'Tipo inválido.'],422);
    if(mb_strlen($q)<2 && !ctype_digit($q))respond(true,['items'=>[]]);
    $like='%'.$q.'%';$id=ctype_digit($q)?(int)$q:0;
    $queries=[
      'post'=>["SELECT p.id_post AS id,CONCAT('Publicação #',p.id_post,' · ',u.nm_usuario,' · ',LEFT(p.conteudo,80)) AS label FROM social_posts p JOIN usuario u ON u.id_usuario=p.id_usuario WHERE p.id_post=? OR p.conteudo LIKE ? OR u.nm_usuario LIKE ? ORDER BY p.id_post DESC LIMIT 20",[$id,$like,$like]],
      'comment'=>["SELECT c.id_comentario AS id,CONCAT('Comentário #',c.id_comentario,' · ',u.nm_usuario,' · ',LEFT(c.conteudo,80)) AS label FROM social_post_comentarios c JOIN usuario u ON u.id_usuario=c.id_usuario WHERE c.id_comentario=? OR c.conteudo LIKE ? OR u.nm_usuario LIKE ? ORDER BY c.id_comentario DESC LIMIT 20",[$id,$like,$like]],
      'place'=>["SELECT l.id_local AS id,CONCAT('Local #',l.id_local,' · ',l.nome) AS label FROM locais l WHERE l.id_local=? OR l.nome LIKE ? OR l.cidade LIKE ? ORDER BY l.id_local DESC LIMIT 20",[$id,$like,$like]],
      'review'=>["SELECT a.id_avaliacao AS id,CONCAT('Avaliação #',a.id_avaliacao,' · ',l.nome,' · ',LEFT(a.resenha,60)) AS label FROM avaliacoes a JOIN locais l ON l.id_local=a.id_local WHERE a.id_avaliacao=? OR a.resenha LIKE ? OR l.nome LIKE ? ORDER BY a.id_avaliacao DESC LIMIT 20",[$id,$like,$like]],
      'community'=>["SELECT c.id_comunidade AS id,CONCAT('Comunidade #',c.id_comunidade,' · ',c.nome) AS label FROM social_comunidades c WHERE c.id_comunidade=? OR c.nome LIKE ? OR c.descricao LIKE ? ORDER BY c.id_comunidade DESC LIMIT 20",[$id,$like,$like]],
      'user'=>["SELECT u.id_usuario AS id,CONCAT('Usuário #',u.id_usuario,' · ',u.nm_usuario,' · ',u.email_usuario) AS label FROM usuario u WHERE u.id_usuario=? OR u.nm_usuario LIKE ? OR u.email_usuario LIKE ? ORDER BY u.id_usuario DESC LIMIT 20",[$id,$like,$like]],
    ];
    [$sql,$params]=$queries[$type];$s=$pdo->prepare($sql);$s->execute($params);respond(true,['items'=>$s->fetchAll(PDO::FETCH_ASSOC)]);
}
if($action==='admin_delete_content'){
    requireAdministrator();$d=input();requireCsrf($d);
    $type=(string)($d['type']??'');$id=(int)($d['id']??0);
    if($id<1 || !in_array($type,['post','comment','place','review','community','user'],true))respond(false,['message'=>'Tipo ou ID inválido.'],422);
    if($type==='community'){destroyCommunity($pdo,$id);respond(true,['message'=>'Comunidade excluída.']);}
    if($type==='user'){
        if($id===$uid)respond(false,['message'=>'Não é possível excluir a própria conta.'],403);
        $s=$pdo->prepare('DELETE FROM usuario WHERE id_usuario=?');$s->execute([$id]);
    }elseif($type==='post'){
        $paths=cleanupDeletedPost($pdo,$id);
        $pdo->beginTransaction();
        if(optionalSocialTableExists($pdo,'social_post_anexos'))$pdo->prepare('DELETE FROM social_post_anexos WHERE id_post=?')->execute([$id]);
        if(optionalSocialTableExists($pdo,'social_post_leituras'))$pdo->prepare('DELETE FROM social_post_leituras WHERE id_post=?')->execute([$id]);
        $s=$pdo->prepare('DELETE FROM social_posts WHERE id_post=?');$s->execute([$id]);$deleted=$s->rowCount();$pdo->commit();
        if($deleted)foreach($paths as $path)removeStoredUpload($path);
    }elseif($type==='comment'){
        $pdo->beginTransaction();$pdo->prepare('UPDATE social_post_comentarios SET id_comentario_pai=NULL WHERE id_comentario_pai=?')->execute([$id]);$s=$pdo->prepare('DELETE FROM social_post_comentarios WHERE id_comentario=?');$s->execute([$id]);$pdo->commit();
    }elseif($type==='place'){
        $s=$pdo->prepare('DELETE FROM locais WHERE id_local=?');$s->execute([$id]);
    }else{
        $s=$pdo->prepare('DELETE FROM avaliacoes WHERE id_avaliacao=?');$s->execute([$id]);
    }
    if(!$s->rowCount())respond(false,['message'=>'Registro não encontrado.'],404);
    respond(true,['message'=>'Conteúdo excluído.']);
}
if($action==='admin_punish_user'){
    requireAdministrator();$d=input();requireCsrf($d);$user=(int)($d['user']??0);$type=(string)($d['type']??'');$reason=mb_substr(trim((string)($d['reason']??'')),0,500);
    if($user<1||$user===$uid||!in_array($type,['publicar','cadastrar_locais'],true)||mb_strlen($reason)<5)respond(false,['message'=>'Informe usuário, permissão e motivo válido.'],422);
    $exists=$pdo->prepare('SELECT 1 FROM usuario WHERE id_usuario=?');$exists->execute([$user]);if(!$exists->fetchColumn())respond(false,['message'=>'Usuário não encontrado.'],404);
    $pdo->prepare('UPDATE usuario_punicoes SET revogada_em=NOW() WHERE id_usuario=? AND tipo=? AND revogada_em IS NULL AND expira_em>NOW()')->execute([$user,$type]);
    $pdo->prepare('INSERT INTO usuario_punicoes(id_usuario,id_administrador,tipo,motivo,expira_em) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY))')->execute([$user,$uid,$type,$reason]);
    respond(true,['message'=>'Permissão suspensa por 30 dias.']);
}
if($action==='admin_restore_user_permission'){
    requireAdministrator();$d=input();requireCsrf($d);$user=(int)($d['user']??0);$type=(string)($d['type']??'');if($user<1||!in_array($type,['publicar','cadastrar_locais'],true))respond(false,['message'=>'Permissão inválida.'],422);
    $pdo->prepare('UPDATE usuario_punicoes SET revogada_em=NOW() WHERE id_usuario=? AND tipo=? AND revogada_em IS NULL AND expira_em>NOW()')->execute([$user,$type]);respond(true,['message'=>'Permissão restaurada.']);
}
if($action==='admin_delete_user'){
    requireAdministrator();$d=input();requireCsrf($d);$user=(int)($d['user']??0);if($user<1||$user===$uid)respond(false,['message'=>'Você não pode excluir a própria conta administrativa.'],422);
    $s=$pdo->prepare('DELETE FROM usuario WHERE id_usuario=?');$s->execute([$user]);if(!$s->rowCount())respond(false,['message'=>'Usuário não encontrado.'],404);respond(true,['message'=>'Conta excluída permanentemente.']);
}
if($action==='places'){$s=$pdo->query("SELECT id_local,nome,tipo,descricao,logradouro,numero,bairro,cidade,uf,cep,latitude,longitude,imagem_principal,acessibilidades FROM locais WHERE status='aprovado' ORDER BY nome");respond(true,['places'=>$s->fetchAll()]);}
if ($action === 'report_preview') {
    apiMethod('GET');
    $type = (string) ($_GET['type'] ?? '');
    $id = (int) ($_GET['id'] ?? 0);
    if ($id < 1) respond(false, ['message' => 'Conteúdo inválido.'], 422);
    reportSnapshot($pdo, $type, $id, $uid);
    respond(true, ['image_url' => reportImage($pdo, $type, $id)]);
}
if($action==='moderation_reports'){
    if(!isAdministrator())respond(false,['message'=>'Apenas administradores podem acessar as denúncias.'],403);
    $filter=(string)($_GET['status']??'pendente');$allowed=['pendente','analise','resolvida','arquivada','todas'];if(!in_array($filter,$allowed,true))$filter='pendente';
    $counts=['pendente'=>0,'analise'=>0,'resolvida'=>0,'arquivada'=>0];$rows=$pdo->query("SELECT status,COUNT(*) total FROM social_denuncias GROUP BY status")->fetchAll();foreach($rows as $countRow)$counts[(string)$countRow['status']]=(int)$countRow['total'];
    $sql="SELECT d.*,r.nm_usuario denunciante_nome,m.nm_usuario moderador_nome, lo.nm_usuario AS local_autor_nome FROM social_denuncias d LEFT JOIN locais l ON d.tipo_alvo='local' AND l.id_local=d.id_alvo LEFT JOIN usuario lo ON lo.id_usuario=l.id_usuario_criador JOIN usuario r ON r.id_usuario=d.id_denunciante LEFT JOIN usuario m ON m.id_usuario=d.id_moderador";$params=[];if($filter!=='todas'){$sql.=' WHERE d.status=?';$params[]=$filter;}$sql.=' ORDER BY CASE d.status WHEN \'pendente\' THEN 1 WHEN \'analise\' THEN 2 WHEN \'resolvida\' THEN 3 ELSE 4 END,d.atualizado_em DESC';$s=$pdo->prepare($sql);$s->execute($params);$reports=$s->fetchAll();
    foreach($reports as &$report){$report['target_url']=reportTargetUrl($pdo,$report,$uid);$report['image_url']=reportImage($pdo,(string)$report['tipo_alvo'],(int)$report['id_alvo']);$report['id_denuncia']=(int)$report['id_denuncia'];$report['id_alvo']=(int)$report['id_alvo'];}unset($report);respond(true,['reports'=>$reports,'counts'=>$counts,'filter'=>$filter]);
}
if($action==='moderation_report_update'){
    if(!isAdministrator())respond(false,['message'=>'Apenas administradores podem moderar denúncias.'],403);$d=input();requireCsrf($d);$id=(int)($d['report']??0);$status=(string)($d['status']??'');$resolution=mb_substr(trim((string)($d['resolution']??'')),0,1000);$allowed=['pendente','analise','resolvida','arquivada'];if($id<1||!in_array($status,$allowed,true))respond(false,['message'=>'Atualização de moderação inválida.'],422);if(in_array($status,['resolvida','arquivada'],true)&&mb_strlen($resolution)<5)respond(false,['message'=>'Informe uma observação de resolução com pelo menos 5 caracteres.'],422);
    $resolved=in_array($status,['resolvida','arquivada'],true);$s=$pdo->prepare("UPDATE social_denuncias SET status=?,id_moderador=?,resolucao=?,resolvido_em=".($resolved?'CURRENT_TIMESTAMP':'NULL').",atualizado_em=CURRENT_TIMESTAMP WHERE id_denuncia=?");$s->execute([$status,$uid,$resolution!==''?$resolution:null,$id]);if(!$s->rowCount()){$check=$pdo->prepare('SELECT 1 FROM social_denuncias WHERE id_denuncia=?');$check->execute([$id]);if(!$check->fetchColumn())respond(false,['message'=>'Denúncia não encontrada.'],404);}respond(true,['message'=>'Denúncia atualizada.','status'=>$status]);
}
if($action==='report'){
    $d=input();requireCsrf($d);$type=(string)($d['type']??'');$target=(int)($d['id']??0);$reason=(string)($d['reason']??'');$details=mb_substr(trim((string)($d['details']??'')),0,1000);$source=cleanReportSource((string)($d['source']??''));$allowedTypes=['post','comentario','usuario','comunidade','local'];$allowedReasons=['spam','odio','assedio','violencia','conteudo_improprio','outro'];if(!in_array($type,$allowedTypes,true)||$target<1)respond(false,['message'=>'Conteúdo inválido para denúncia.'],422);if(!in_array($reason,$allowedReasons,true))respond(false,['message'=>'Selecione um motivo válido.'],422);if($reason==='outro'&&mb_strlen($details)<10)respond(false,['message'=>'Explique o motivo da denúncia em pelo menos 10 caracteres.'],422);
    $snapshot=reportSnapshot($pdo,$type,$target,$uid);if((int)$snapshot['owner']===$uid)respond(false,['message'=>'Você não pode denunciar seu próprio conteúdo ou perfil.'],422);
    $existing=$pdo->prepare('SELECT id_denuncia,status FROM social_denuncias WHERE id_denunciante=? AND tipo_alvo=? AND id_alvo=?');$existing->execute([$uid,$type,$target]);$previous=$existing->fetch();
    $s=$pdo->prepare("INSERT INTO social_denuncias(id_denunciante,tipo_alvo,id_alvo,motivo,detalhes,alvo_titulo,alvo_resumo,origem_path,status,id_moderador,resolucao,resolvido_em) VALUES(?,?,?,?,?,?,?,?,'pendente',NULL,NULL,NULL) ON DUPLICATE KEY UPDATE motivo=VALUES(motivo),detalhes=VALUES(detalhes),alvo_titulo=VALUES(alvo_titulo),alvo_resumo=VALUES(alvo_resumo),origem_path=COALESCE(VALUES(origem_path),origem_path),status='pendente',id_moderador=NULL,resolucao=NULL,resolvido_em=NULL,atualizado_em=CURRENT_TIMESTAMP");$s->execute([$uid,$type,$target,$reason,$details!==''?$details:null,$snapshot['title'],$snapshot['summary'],$source]);
    respond(true,['message'=>$previous?'Denúncia atualizada e reenviada para análise.':'Denúncia enviada para a moderação.','updated'=>(bool)$previous]);
}
respond(false,['message'=>'Ação inválida.'],400);
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$diagnostico=bin2hex(random_bytes(4));error_log('[LibrasHub Web Social]['.($action??'desconhecida').']['.$diagnostico.'] '.$e->getMessage());respond(false,['message'=>'Módulo Social indisponível. Código de diagnóstico: '.$diagnostico],500);}
