<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/configs/config.php';
require_once __DIR__ . '/configs/social_schema.php';
if (empty($_SESSION['usuario_id'])) { header('Location: Login.php?redirect=chats.php'); exit; }
ensureSocialSchema($pdo);
$uid = (int)$_SESSION['usuario_id'];
$statement = $pdo->prepare('SELECT nm_usuario,social_handle,foto_perfil,tp_usuario,is_community_user FROM usuario WHERE id_usuario=?');
$statement->execute([$uid]);
$me = $statement->fetch();
if (!$me) { session_destroy(); header('Location: Login.php'); exit; }
$_SESSION['usuario_nome'] = $me['nm_usuario'];
$_SESSION['usuario_tipo'] = $me['tp_usuario'];
$isAdmin = strcasecmp(trim((string)$me['tp_usuario']), 'Administrador') === 0;
$canCreate = $isAdmin || !empty($me['is_community_user']);
if (empty($_SESSION['social_csrf'])) $_SESSION['social_csrf'] = bin2hex(random_bytes(24));
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <title>Chats | LibrasHub</title>
  <link rel="icon" href="../static/images/librashub-logo.png">
  <link rel="stylesheet" href="../static/css/style.css?v=80">
  <link rel="stylesheet" href="../static/css/app-shell.css?v=80">
  <link rel="stylesheet" href="../static/css/sidebar.css">
  <link rel="stylesheet" href="../static/css/social.css?v=83">
  <link rel="stylesheet" href="../static/css/report-modal.css?v=66">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
<link rel="stylesheet" href="../static/css/layout.css?v=82">
<link rel="stylesheet" href="../static/css/chat-experience.css">
<link rel="stylesheet" href="../static/css/chat-search-alignment.css?v=2">
</head>
<body class="app-shell app-dashboard social-chat-page">
<?php $sidebarId = 'sidebarMenu'; include __DIR__ . '/partials/sidebar.php'; ?>
<main class="content" id="conteudo-principal">
  <div class="social-layout">
    <aside class="social-left" aria-label="Conversas">
      <div class="social-brand">
        <div class="social-brand__row">
          <div><h1>Chats</h1><small class="my-handle">Seu ID: @<?= htmlspecialchars((string)$me['social_handle']) ?></small></div>
          <?php if ($canCreate): ?><button class="icon-button" id="createCommunity" type="button" aria-label="Criar comunidade" title="Criar comunidade"><i class="fa-solid fa-plus"></i></button><?php endif; ?>
        </div>
        <a class="chat-feed-link" href="social.php"><i class="fa-solid fa-arrow-left"></i>Voltar para o feed</a>
        <div class="social-search"><i class="fa-solid fa-magnifying-glass"></i><input id="globalSearch" type="search" placeholder="Nome ou @ID único" aria-label="Buscar comunidade ou usuário"><div class="search-results" id="searchResults"></div></div>
      </div>
      <div class="social-tabs" role="group" aria-label="Tipos de conversa"><button class="social-tab is-active" type="button" data-list="communities">Comunidades <span class="activity-count" data-activity-total="communities" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span></button><button class="social-tab" type="button" data-list="private">Chats privados <span class="activity-count" data-activity-total="private" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span></button></div>
      <div class="social-list" id="socialList"></div>
    </aside>
    <section class="social-main">
      <header class="social-toolbar">
        <div class="social-toolbar__title"><button class="icon-button social-back" id="chatBack" type="button" hidden aria-label="Voltar"><i class="fa-solid fa-arrow-left"></i></button><h2 id="chatTitle">Comunidades</h2></div>
        <button class="ui-button ui-button--secondary community-manage-button" id="communityManageButton" type="button" hidden><i class="fa-solid fa-gear"></i>Gerenciar</button>
        <div class="private-chat-actions" id="privateChatActions" hidden>
          <a class="ui-button ui-button--secondary" id="privateContactLink" hidden>Ver perfil</a>
          <button class="ui-button ui-button--secondary" id="wallpaperButton" type="button" hidden>Fundo da conversa</button>
        </div>
      </header>
      <div class="social-content">
        <div class="social-welcome is-active" id="welcome"><div class="social-welcome__inner"><div class="social-welcome__icon"><i class="fa-solid fa-comments"></i></div><h2 id="socialWelcomeTitle">Explore suas comunidades</h2><p id="socialWelcomeText">Selecione uma comunidade na lista para ler e publicar.</p><a class="ui-button ui-button--secondary" href="social.php">Explorar o feed</a></div></div>
        <div class="chat-view" id="chatView">
          <div class="messages" id="messages" data-wallpaper="padrao" role="log" aria-live="polite" aria-relevant="additions text" aria-label="Mensagens da conversa" tabindex="0"></div>
          <form class="composer" id="messageForm" enctype="multipart/form-data">
            <div class="reply-preview" id="replyPreview" hidden><div><strong id="replyAuthor"></strong><span id="replyText"></span></div><button class="icon-button" id="cancelReply" type="button" aria-label="Cancelar resposta"><i class="fa-solid fa-xmark"></i></button></div>
            <div class="composer-preview" id="messagePreview" hidden></div>
            <div class="media-menu"><label class="icon-button" title="Enviar imagem"><i class="fa-solid fa-image"></i><input id="imageInput" type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" hidden></label><label class="icon-button" title="Enviar figurinha"><i class="fa-solid fa-note-sticky"></i><input id="stickerInput" type="file" accept="image/png,image/webp,image/gif" hidden></label></div>
            <textarea id="messageText" rows="1" maxlength="4000" placeholder="Escreva uma mensagem" aria-label="Mensagem"></textarea>
            <button class="icon-button composer-send" type="submit" aria-label="Enviar"><i class="fa-solid fa-paper-plane"></i></button>
          </form>
        </div>
        <div class="community-view" id="communityView"></div>
      </div>
    </section>
  </div>
</main>

<dialog class="chat-wallpaper-dialog ui-card" id="wallpaperDialog" aria-labelledby="wallpaperTitle">
  <form id="wallpaperForm">
    <h2 id="wallpaperTitle">Fundo da conversa</h2>
    <label class="ui-field">Papel de parede
      <select name="wallpaper" id="wallpaperSelect">
        <option value="padrao">Padrão do tema</option>
        <option value="ondas">Ondas</option>
        <option value="geometrico">Geométrico</option>
        <option value="pontos">Pontos</option>
      </select>
    </label>
    <div class="chat-wallpaper-sample" id="wallpaperSample" data-wallpaper="padrao" aria-hidden="true"></div>
    <p id="wallpaperStatus" role="status"></p>
    <div class="wallpaper-dialog-actions">
      <button class="ui-button ui-button--secondary" type="button" id="cancelWallpaper">Cancelar</button>
      <button class="ui-button" type="submit">Salvar fundo</button>
    </div>
  </form>
</dialog>

<?php if ($canCreate): ?>
<div class="social-dialog" id="communityDialog" role="dialog" aria-modal="true" aria-labelledby="communityDialogTitle">
  <form class="social-dialog__card ui-card social-form" id="communityForm" enctype="multipart/form-data">
    <div class="social-dialog__head"><h2 id="communityDialogTitle">Criar comunidade</h2><button type="button" class="icon-button" data-close aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="ui-field"><label for="communityName">Nome</label><input id="communityName" name="name" maxlength="100" required></div>
    <div class="ui-field"><label for="communityDescription">Descrição</label><textarea id="communityDescription" name="description" minlength="10" maxlength="500" required></textarea></div>
    <div class="ui-field"><label for="communityImage">Foto da comunidade</label><input id="communityImage" name="image" type="file" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG ou WebP, até 5 MB.</small></div>
    <div class="selected-media-preview" id="communityCreatePreview" hidden></div>
    <label class="social-checkbox"><input type="checkbox" name="private" value="1">Comunidade privada</label>
    <div id="communityStatus" role="status"></div><button class="ui-button" type="submit">Criar comunidade</button>
  </form>
</div>
<?php endif; ?>

<div class="social-dialog" id="editDialog" role="dialog" aria-modal="true" aria-labelledby="editDialogTitle">
  <form class="social-dialog__card ui-card social-form" id="editForm">
    <div class="social-dialog__head"><h2 id="editDialogTitle">Editar conteúdo</h2><button type="button" class="icon-button" data-close aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div>
    <div class="ui-field"><label for="editText">Texto</label><textarea id="editText" name="text" maxlength="4000"></textarea></div>
    <div id="editStatus" role="status"></div><div class="dialog-actions"><button type="button" class="ui-button ui-button--secondary" data-close>Cancelar</button><button class="ui-button" type="submit">Salvar alterações</button></div>
  </form>
</div>

<div class="social-dialog" id="chatNoticeDialog" role="dialog" aria-modal="true" aria-labelledby="chatNoticeTitle">
  <div class="social-dialog__card ui-card social-form"><div class="social-dialog__head"><h2 id="chatNoticeTitle">LibrasHub</h2><button type="button" class="icon-button" data-close aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div><p id="chatNoticeMessage"></p><button class="ui-button" type="button" data-close>Entendi</button></div>
</div>

<div class="social-dialog" id="confirmDialog" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
  <div class="social-dialog__card ui-card social-form"><div class="social-dialog__head"><h2 id="confirmTitle">Confirmar ação</h2><button type="button" class="icon-button" data-confirm="false" data-dialog-dismiss aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div><p id="confirmMessage"></p><div class="dialog-actions"><button class="ui-button ui-button--secondary" type="button" data-confirm="false">Cancelar</button><button class="ui-button ui-button--danger" type="button" data-confirm="true">Confirmar</button></div></div>
</div>

<div class="social-dialog" id="manageDialog" role="dialog" aria-modal="true" aria-labelledby="manageDialogTitle">
  <div class="social-dialog__card social-dialog__card--wide ui-card">
    <div class="social-dialog__head"><h2 id="manageDialogTitle">Gerenciar comunidade</h2><button type="button" class="icon-button" data-close aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div>
    <form class="social-form community-settings-form" id="manageForm" enctype="multipart/form-data" data-owner-only>
      <div class="ui-field"><label for="manageName">Nome</label><input id="manageName" name="name" maxlength="100" required></div>
      <div class="ui-field"><label for="manageDescription">Descrição</label><textarea id="manageDescription" name="description" minlength="10" maxlength="500" required></textarea></div>
      <div class="ui-field"><label for="manageImage">Nova foto da comunidade</label><input id="manageImage" name="image" type="file" accept="image/jpeg,image/png,image/webp"><small>Opcional. JPG, PNG ou WebP, até 5 MB.</small></div>
      <div class="selected-media-preview" id="manageImagePreview" hidden></div>
      <label class="social-checkbox"><input id="managePrivate" type="checkbox" name="private" value="1">Comunidade privada</label>
      <div id="manageStatus" role="status"></div><button class="ui-button" type="submit">Salvar informações</button><button id="deleteCommunityButton" class="ui-button ui-button--secondary" type="button" style="color:#b91c1c;border-color:currentColor"><i class="fa-solid fa-trash-can"></i> Excluir comunidade</button>
    </form>
    <section class="community-members-panel" aria-labelledby="membersTitle">
      <div class="members-heading"><div><h3 id="membersTitle">Membros</h3><p id="membersHelp">Pesquise por nome, @ID ou número, defina moderadores, aprove solicitações ou remova participantes.</p></div></div>
      <form class="member-add-form" id="memberAddForm" data-owner-only><label class="sr-only" for="memberHandle">Pesquisar usuário</label><div class="member-search-field"><input id="memberHandle" name="query" type="search" placeholder="Nome, @ID ou número" autocomplete="off" required><input id="memberUserId" name="user" type="hidden"><div class="member-search-results" id="memberSearchResults"></div></div><button class="ui-button" type="submit"><i class="fa-solid fa-user-plus"></i>Adicionar</button></form>
      <div class="member-view-tabs" role="group" aria-label="Gestão de participantes"><button class="member-view-tab is-active" type="button" data-member-view="requests" data-owner-only>Solicitações <span id="requestCount">0</span></button><button class="member-view-tab" type="button" data-member-view="members">Membros</button></div>
      <div id="memberStatus" class="member-status" role="status"></div><div class="community-member-list" id="communityMemberList"></div>
    </section>
  </div>
</div>

<script>
const API='ajax/social_api.php',EVENTS='ajax/social_events.php',CSRF=<?= json_encode($_SESSION['social_csrf']) ?>,ME=<?= $uid ?>;
const REQUESTED_CHAT=Number(new URLSearchParams(location.search).get('chat')||0),REQUESTED_COMMUNITY=Number(new URLSearchParams(location.search).get('community')||0);
let data={communities:[],chats:[]},tab=new URLSearchParams(location.search).get('tab')==='private'?'private':'communities';
document.body.classList.toggle("private-chat-tab", tab === "private");
let communityViewRevision=0;
let activeChat=0,activeCommunity=null,source=null,timer,messageSync=null,openedRequestedChat=false,openedRequestedCommunity=false,editContext=null,replyingTo=null,communityMembers=[],memberView='requests';
const esc=value=>String(value??'').replace(/[&<>'"]/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[char]));
async function api(action,options={}){const response=await fetch(API+'?'+new URLSearchParams({action,...(options.query||{})}),options.fetch);const result=await response.json().catch(()=>({ok:false,message:'Resposta inválida.'}));if(!response.ok||!result.ok)throw new Error(result.message||'Falha na operação.');return result}
function avatar(photo,name,className='social-avatar'){return photo?`<span class="${className}"><img src="${esc(urlDaMidiaMobile(photo))}" alt="Foto de ${esc(name)}"></span>`:`<span class="${className}" aria-hidden="true">${esc(name?.[0]||'U')}</span>`}
function communityAvatar(community,className='social-avatar'){return community.imagem_capa?`<span class="${className}"><img src="${esc(urlDaMidiaMobile(community.imagem_capa))}" alt="Foto da comunidade ${esc(community.nome)}"></span>`:`<span class="${className}" aria-hidden="true"><i class="fa-solid fa-users"></i></span>`}
function showChatNotice(message,title='LibrasHub'){chatNoticeTitle.textContent=title;chatNoticeMessage.textContent=message;chatNoticeDialog.classList.add('is-open')}
let confirmResolver=null;function askConfirmation(message,title='Confirmar ação'){confirmTitle.textContent=title;confirmMessage.textContent=message;confirmDialog.classList.add('is-open');return new Promise(resolve=>{confirmResolver=resolve})}function closeConfirmation(result=false){confirmDialog.classList.remove('is-open');const resolve=confirmResolver;confirmResolver=null;if(resolve)resolve(result)}confirmDialog.addEventListener('click',event=>{const button=event.target.closest('[data-confirm]');if(!button&&event.target!==confirmDialog)return;closeConfirmation(button?.dataset.confirm==='true')});
const activity = window.LibrasHubActivity;
const privateActions = document.getElementById('privateChatActions');
const contactLink = document.getElementById('privateContactLink');
const wallpaperControl = document.getElementById('wallpaperButton');
const wallpaperDialog = document.getElementById('wallpaperDialog');
const wallpaperForm = document.getElementById('wallpaperForm');
const wallpaperSelect = document.getElementById('wallpaperSelect');
const wallpaperSample = document.getElementById('wallpaperSample');
const wallpaperStatus = document.getElementById('wallpaperStatus');
let communitySeenThrough = 0;
let chatReadThrough = 0;
let chatReadPending = 0;

function setView(id) {
    document.body.classList.toggle('community-is-open', id === 'communityView');
    ['welcome', 'chatView', 'communityView'].forEach(view => {
        document.getElementById(view).classList.toggle('is-active', view === id);
    });
    chatBack.hidden = id === 'welcome';
    document.querySelector('.social-layout').classList.toggle('has-conversation', id !== 'welcome');
    if (id !== 'communityView') communityManageButton.hidden = true;
    privateActions.hidden = id !== 'chatView';
}

function closeChatStream() {
    source?.close();
    clearInterval(messageSync);
    source = null;
    messageSync = null;
    activeChat = 0;
}

function resetConversation() {
    communityViewRevision++;
    closeChatStream();
    wallpaperDialog.close();
    activeCommunity = null;
    communitySeenThrough = 0;
    clearReply();
    chatTitle.textContent = tab === 'private' ? 'Chats privados' : 'Comunidades';
    setView('welcome');
}

chatBack.addEventListener('click', resetConversation);

function acknowledgeCommunity() {
    if (document.hidden || !activeCommunity || !communitySeenThrough) return;
    const community = Number(activeCommunity.id_comunidade);
    const through = communitySeenThrough;
    communitySeenThrough = 0;
    const restore = () => {
        if (Number(activeCommunity?.id_comunidade) === community) {
            communitySeenThrough = Math.max(communitySeenThrough, through);
        }
    };
    void activity.mark('read_community', {community, through}, CSRF)
        .then(success => { if (!success) restore(); }).catch(restore);
}

function acknowledgeCommunityPosts(posts) {
    communitySeenThrough = Math.max(communitySeenThrough, ...posts.map(post => Number(post.id_post)));
    acknowledgeCommunity();
}

function atChatBottom() {
    return messages.scrollHeight - messages.scrollTop - messages.clientHeight < 28;
}

async function acknowledgeChat() {
    const chat = activeChat;
    const through = lastMessage();
    if (!chat || document.hidden || chatReadPending === chat || through <= chatReadThrough || !atChatBottom()) return;
    chatReadPending = chat;
    try {
        if (await activity.mark('read_chat', {chat, through}, CSRF) && chat === activeChat) {
            chatReadThrough = Math.max(chatReadThrough, through);
        }
    } catch {
        // O scroll, a próxima mensagem ou o retorno à aba tentam novamente.
    } finally {
        if (chatReadPending === chat) chatReadPending = 0;
        if (chat === activeChat && lastMessage() > through) void acknowledgeChat();
    }
}

document.addEventListener('visibilitychange', () => {
    acknowledgeCommunity();
    void acknowledgeChat();
});
messages.addEventListener('scroll', () => { void acknowledgeChat(); }, {passive:true});

async function overview(){try{
    data = await api('overview');
    try { data.popular = (await api('discover_communities')).popular; }
    catch { data.popular = null; }if(REQUESTED_CHAT&&!openedRequestedChat){const requested=data.chats.find(chat=>Number(chat.id_chat)===REQUESTED_CHAT&&chat.tipo==='privado');if(requested){openedRequestedChat=true;tab='private';renderList();await openChat(Number(requested.id_chat),requested.titulo||'Conversa privada');return}}if(REQUESTED_COMMUNITY&&!openedRequestedCommunity){
    openedRequestedCommunity=true;tab='communities';renderList();
    await openCommunity(REQUESTED_COMMUNITY);return;
}renderList()}catch(error){socialList.innerHTML=`<div class="social-empty">${esc(error.message)}</div>`}}
function renderList() {
    const isPrivate = tab === 'private';
    document.getElementById('socialWelcomeTitle').textContent = isPrivate ? 'Chats privados' : 'Explore suas comunidades';
    document.getElementById('socialWelcomeText').textContent = isPrivate
        ? 'Abra uma conversa ou busque alguém pelo nome ou @ID.'
        : 'Selecione uma comunidade ou descubra novos grupos públicos.';
    document.body.classList.toggle('private-chat-tab', isPrivate);
    document.querySelectorAll('.social-tab').forEach(button => {
        const selected = button.dataset.list === tab;
        button.classList.toggle('is-active', selected);
        button.setAttribute('aria-pressed', String(selected));
    });

    if (isPrivate) {
        const chats = data.chats.filter(chat => chat.tipo === 'privado');
        socialList.innerHTML = chats.map(chat => `<button class="social-item" type="button" data-chat="${Number(chat.id_chat)}">
            ${avatar(chat.foto_perfil, chat.titulo)}<span class="social-item__body"><strong>${esc(chat.titulo || 'Conversa privada')}</strong><small>Chat privado</small></span>
            ${activity.badge('chats', chat.id_chat)}</button>`).join('')
            || '<p class="social-empty">Busque uma pessoa para iniciar uma conversa.</p>';
    } else {
        const memberships = data.communities.map(community => `<button class="social-item" type="button" data-community="${Number(community.id_comunidade)}">
            ${communityAvatar(community)}<span class="social-item__body"><strong>${esc(community.nome)}</strong>
            <small>${Number(community.privada) ? 'Privada' : 'Pública'} · ${Number(community.membros)} membro(s)</small></span>
            ${activity.badge('communities', community.id_comunidade)}</button>`).join('')
            || '<p class="social-empty">Você ainda não participa de nenhuma comunidade.</p>';
        const popular = data.popular?.map(community => `<button class="social-item" type="button" data-join-popular="${Number(community.id_comunidade)}">
            <span class="social-avatar" aria-hidden="true"><i class="fa-solid fa-users"></i></span>
            <span class="social-item__body"><strong>${esc(community.nome)}</strong>
            <small>${Number(community.membros)} membro(s) · Participar</small></span></button>`).join('');
        const discovery = popular || (data.popular === null
            ? '<p class="social-empty">Não foi possível carregar as sugestões. <button type="button" class="ui-button ui-button--secondary" data-retry-popular>Tentar novamente</button></p>'
            : '<p class="social-empty">Nenhuma nova comunidade pública disponível.</p>');
        socialList.innerHTML = `<section aria-labelledby="myCommunitiesTitle"><h2 class="community-list-heading" id="myCommunitiesTitle">Minhas comunidades</h2>${memberships}</section>
            <section aria-labelledby="popularCommunitiesTitle"><h2 class="community-list-heading" id="popularCommunitiesTitle">Comunidades populares</h2>${discovery}</section>`;
    }
    activity.refreshBadges();
}

document.querySelector('.social-tabs').addEventListener('click', event => {
    const button = event.target.closest('[data-list]');
    if (!button) return;
    tab = button.dataset.list;
    history.replaceState({}, '', `chats.php?tab=${tab}`);
    resetConversation();
    renderList();
});

socialList.addEventListener('click', async event => {
    const community = event.target.closest('[data-community]');
    const chat = event.target.closest('[data-chat]');
    const popular = event.target.closest('[data-join-popular]');
    if (community) void openCommunity(Number(community.dataset.community));
    if (chat) void openChat(Number(chat.dataset.chat), chat.querySelector('strong').textContent);
    if (event.target.closest('[data-retry-popular]')) await overview();
    if (popular && await askConfirmation('Deseja participar desta comunidade pública?', 'Participar da comunidade')) {
        await requestCommunityMembership(Number(popular.dataset.joinPopular));
    }
});

function urlDaMidiaMobile(valor){
  const original=String(valor||'').trim(); if(!original)return '';
  let decoded=original; try{decoded=decodeURIComponent(original)}catch(_){}
  const match=decoded.match(/(?:^|\/)static\/uploads\/((?:[a-z0-9_-]+\/)*[a-z0-9_.-]+\.(?:jpg|jpeg|png|webp|gif|mp4|webm))(?=$|[?#])/i)||decoded.match(/[?&]file=((?:social|avatars|profiles|locais)\/(?:[a-z0-9_-]+\/)*[a-z0-9_.-]+\.(?:jpg|jpeg|png|webp|gif|mp4|webm))(?=$|[&#])/i);
  return match?'../static/uploads/'+match[1]:original;
}
function communityMedia(p){const primary=p.midia_url?(p.midia_tipo==='video'?`<video class="community-media" controls preload="metadata" src="${esc(urlDaMidiaMobile(p.midia_url))}"></video>`:`<img class="community-media" src="${esc(urlDaMidiaMobile(p.midia_url))}" alt="Mídia" loading="lazy">`):'';const attachments=(p.anexos||[]).filter(f=>f.caminho!==p.midia_url).map(f=>{const src=esc(urlDaMidiaMobile(f.caminho)),name=esc(f.nome_arquivo||'Anexo');return f.mime_type?.startsWith('image/')?`<img class="community-media" src="${src}" alt="${name}" loading="lazy">`:f.mime_type?.startsWith('video/')?`<video class="community-media" controls preload="metadata" src="${src}"></video>`:`<a href="${src}" download target="_blank" rel="noopener noreferrer">${name}</a>`}).join('');return primary+attachments;}
function communityRoleBadge(role){if(role==='dono')return '<span class="community-role-badge is-owner"><i class="fa-solid fa-crown"></i>Dono</span>';if(role==='moderador')return '<span class="community-role-badge is-moderator"><i class="fa-solid fa-shield-halved"></i>Moderador</span>';return ''}
function renderCommunityPost(post){const canDelete=Number(post.id_usuario)===ME||Boolean(activeCommunity?.canModerate),canEdit=Number(post.id_usuario)===ME,report=Number(post.id_usuario)!==ME?`<button type="button" class="post-menu-item report-action" data-report-type="post" data-report-id="${Number(post.id_post)}" data-report-label="Publicação de ${esc(post.nm_usuario)}" data-report-source="${esc(location.pathname)}?tab=communities&community=${Number(activeCommunity?.id_comunidade||0)}#community-post-${Number(post.id_post)}"><i class="fa-regular fa-flag"></i>Denunciar</button>`:'';const menu=canEdit||canDelete||report?`<div class="post-menu"><button type="button" class="post-menu-toggle" data-post-menu-toggle aria-label="Opções da publicação" aria-expanded="false"><i class="fa-solid fa-ellipsis"></i></button><div class="post-menu-popover" hidden>${canEdit?'<button type="button" class="post-menu-item" data-edit-community-post><i class="fa-regular fa-pen-to-square"></i>Editar</button>':''}${canDelete?'<button type="button" class="post-menu-item is-danger" data-delete-community-post><i class="fa-regular fa-trash-can"></i>Excluir</button>':''}${report}</div></div>`:'';return `<article class="social-post community-feed-post ui-card" id="community-post-${Number(post.id_post)}" data-community-post="${Number(post.id_post)}"><div class="social-post__head">${avatar(post.foto_perfil,post.nm_usuario,'post-avatar')}<div><a href="perfil.php?id=${Number(post.id_usuario)}">${esc(post.nm_usuario)}</a>${communityRoleBadge(post.papel_comunidade)}<time>${esc(post.criado_em)}${post.editado_em?' · editado':''}</time></div>${menu}</div>${post.conteudo?`<p>${esc(post.conteudo)}</p>`:''}${communityMedia(post)}<footer class="community-post-actions"><button type="button" data-community-like class="${Number(post.curtiu)?'is-active':''}" aria-label="Curtir publicação"><i class="fa-${Number(post.curtiu)?'solid':'regular'} fa-heart"></i><span>${Number(post.total_curtidas)}</span></button><button type="button" data-community-comments aria-label="Abrir comentários"><i class="fa-regular fa-comment"></i><span>${Number(post.total_comentarios)}</span></button><button type="button" data-community-share aria-label="Compartilhar publicação"><i class="fa-solid fa-arrow-up-from-bracket"></i><span>Compartilhar</span></button></footer><section class="community-comments" hidden></section></article>`}
function communityCommentTree(comments){const grouped=new Map();comments.forEach(comment=>{const parent=Number(comment.id_comentario_pai)||0;if(!grouped.has(parent))grouped.set(parent,[]);grouped.get(parent).push(comment)});const render=comment=>{const children=grouped.get(Number(comment.id_comentario))||[],childHtml=children.map(render).join('');return `<article class="community-comment" data-community-comment="${Number(comment.id_comentario)}"><header><span><a href="perfil.php?id=${Number(comment.id_usuario)}">${esc(comment.nm_usuario)}</a>${communityRoleBadge(comment.papel_comunidade)}</span><time>${esc(comment.criado_em)}</time></header><p>${esc(comment.conteudo)}</p><div class="community-comment-actions"><button type="button" data-community-comment-like class="${Number(comment.curtiu)?'is-active':''}"><i class="fa-${Number(comment.curtiu)?'solid':'regular'} fa-heart"></i><span>${Number(comment.total_curtidas)}</span></button><button type="button" data-community-comment-reply><i class="fa-solid fa-reply"></i>Responder</button>${Number(comment.id_usuario)!==ME?`<button type="button" class="report-action" data-report-type="comentario" data-report-id="${Number(comment.id_comentario)}" data-report-label="Resposta de ${esc(comment.nm_usuario)}" data-report-source="${esc(location.pathname)}?tab=communities&community=${Number(activeCommunity?.id_comunidade||0)}#community-post"><i class="fa-regular fa-flag"></i>Denunciar</button>`:''}</div><form data-community-reply-form hidden><input name="text" maxlength="1200" placeholder="Responder a ${esc(comment.nm_usuario)}" required><button class="ui-button" aria-label="Enviar resposta"><i class="fa-solid fa-paper-plane"></i></button></form>${children.length?`<button type="button" class="community-comment-toggle" data-community-comment-children aria-expanded="false"><i class="fa-solid fa-chevron-down"></i>Ver mais (${children.length} ${children.length===1?'resposta':'respostas'})</button><div class="community-comment-children" hidden>${childHtml}</div>`:''}</article>`};return (grouped.get(0)||[]).map(render).join('')}
async function refreshCommunityComments(post,id){const box=post.querySelector('.community-comments'),result=await api('comments',{query:{post:id}});box.innerHTML=`<div class="community-comment-list">${communityCommentTree(result.comments)||'<p class="community-comments-empty">Nenhum comentário ainda.</p>'}</div><form data-community-comment-form><input name="text" maxlength="1200" placeholder="Escreva um comentário" required><button class="ui-button" aria-label="Enviar comentário"><i class="fa-solid fa-paper-plane"></i></button></form>`;box.hidden=false;post.querySelector('[data-community-comments] span').textContent=result.comments.length;return result.comments.length}
async function requestCommunityMembership(id) {
    try {
        const result = await api('join_community', {
            fetch: {
                method: 'POST', headers: {'Content-Type':'application/json'},
                body: JSON.stringify({csrf: CSRF, id})
            }
        });
        if (result.status === 'ativo') {
            await overview();
            await openCommunity(id);
        } else {
            showChatNotice(result.message, 'Participação na comunidade');
        }
    } catch (error) {
        showChatNotice(error.message);
    }
}

async function openCommunity(id){
    const revision = ++communityViewRevision;
    let result;
    try {
        // Abrir um link direto nunca concede participação nem envia solicitação.
        result = await api('feed', {query:{community:id}});
    } catch (error) {
        if (revision === communityViewRevision) showChatNotice(error.message, 'Acesso à comunidade');
        return;
    }
    if (revision !== communityViewRevision) return;

    history.replaceState({}, '', `chats.php?tab=communities&community=${encodeURIComponent(id)}`);
    closeChatStream();
    wallpaperDialog.close();
    communitySeenThrough = 0;
    activeCommunity = {...result.community, role:result.role, canManage:result.canManage, canModerate:result.canModerate};
    chatTitle.textContent = activeCommunity.nome;
    communityManageButton.hidden = !result.canModerate;
    communityManageButton.innerHTML = result.canManage ? '<i class="fa-solid fa-gear"></i> Gerenciar' : '<i class="fa-solid fa-shield-halved"></i> Moderar membros';
    communityManageButton.innerHTML = '<i class="fa-solid fa-gear" aria-hidden="true"></i>Gerenciar';
    setView('communityView');

communityView.innerHTML=`<div class="community-stream" id="communityStream"><article class="community-hero ui-card"><div class="community-hero__identity">${communityAvatar(activeCommunity,'community-profile-image')}<div><h2>${esc(activeCommunity.nome)}</h2><p>${esc(activeCommunity.descricao)}</p><small>${Number(activeCommunity.membros)} membro(s) · <span data-community-followers>${Number(activeCommunity.seguidores||0)}</span> seguidor(es) · ${activeCommunity.privada==1?'Privada':'Pública'}</small></div><div class="community-hero__actions"><button type="button" class="ui-button ui-button--secondary" data-follow-community aria-pressed="${Boolean(Number(activeCommunity.seguindo_comunidade))}"><i class="fa-solid ${Number(activeCommunity.seguindo_comunidade)?'fa-bell-slash':'fa-bell'}"></i><span>${Number(activeCommunity.seguindo_comunidade)?'Deixar de seguir':'Seguir'}</span></button>${Number(activeCommunity.id_criador)!==ME?`<button type="button" class="ui-button ui-button--secondary" data-report-type="comunidade" data-report-id="${Number(activeCommunity.id_comunidade)}" data-report-label="Comunidade ${esc(activeCommunity.nome)}" data-report-source="${esc(location.pathname)}?tab=communities&community=${Number(activeCommunity.id_comunidade)}"><i class="fa-regular fa-flag"></i>Denunciar</button>`:''}</div></div><button type="button" class="ui-button ui-button--secondary" data-community-refresh>Atualizar publicações ${activity.badge('communities', id)}</button></article><form class="post-composer post-composer--community ui-card" id="communityPost" enctype="multipart/form-data"><label for="communityMessage">Criar publicação</label><textarea id="communityMessage" name="text" maxlength="4000" placeholder="Compartilhe algo com a comunidade"></textarea><div class="selected-media-preview" id="communityMediaPreview" hidden></div><div class="post-composer__actions"><label class="community-media-button"><i class="fa-regular fa-image"></i>Foto ou vídeo<input id="communityMediaInput" type="file" name="media" accept="image/jpeg,image/png,image/webp,video/mp4" hidden></label><span class="community-post-status" role="status"></span><button class="ui-button" type="submit">Publicar</button></div></form><div class="community-post-list">${result.posts.map(renderCommunityPost).join('')||'<div class="social-empty">Nenhuma publicação ainda.</div>'}</div></div>`;const form=document.getElementById('communityPost'),mediaInput=document.getElementById('communityMediaInput'),mediaPreview=document.getElementById('communityMediaPreview');bindPreview(mediaInput,mediaPreview,true);
const stream = document.getElementById('communityStream');
stream.scrollTop = 0;
activity.refreshBadges();
acknowledgeCommunityPosts(result.posts);
stream.querySelector('[data-community-refresh]')?.addEventListener('click', async event => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
        const latest = await api('feed', {query: {community: id}});
        if (stream.isConnected && Number(activeCommunity?.id_comunidade) === id) {
            stream.querySelector('.community-post-list').innerHTML =
                latest.posts.map(renderCommunityPost).join('') || '<div class="social-empty">Nenhuma publicação ainda.</div>';
            acknowledgeCommunityPosts(latest.posts);
        }
    } catch (error) { showChatNotice(error.message); }
    finally { button.disabled = false; }
});
form.addEventListener('submit',async event=>{event.preventDefault();const status=form.querySelector('.community-post-status'),formData=new FormData(form);status.textContent='Publicando...';formData.append('csrf',CSRF);formData.append('community',id);try{await api('post',{fetch:{method:'POST',body:formData}});await openCommunity(id)}catch(error){status.textContent=error.message}});
communityView.querySelector('[data-follow-community]')?.remove();const communityMeta=communityView.querySelector('.community-hero__identity small');if(communityMeta)communityMeta.textContent=`${Number(activeCommunity.membros)} membro(s) · ${activeCommunity.privada==1?'Privada':'Pública'}`;
communityView.onclick=async event=>{const post=event.target.closest('[data-community-post]');if(!post)return;const postId=Number(post.dataset.communityPost),menuToggle=event.target.closest('[data-post-menu-toggle]'),edit=event.target.closest('[data-edit-community-post]'),remove=event.target.closest('[data-delete-community-post]'),like=event.target.closest('[data-community-like]'),comments=event.target.closest('[data-community-comments]'),share=event.target.closest('[data-community-share]'),reply=event.target.closest('[data-community-comment-reply]'),commentLike=event.target.closest('[data-community-comment-like]'),childrenToggle=event.target.closest('[data-community-comment-children]');
try{if(menuToggle){const popover=menuToggle.nextElementSibling,expanded=menuToggle.getAttribute('aria-expanded')==='true';communityView.querySelectorAll('.post-menu-popover').forEach(menu=>{if(menu!==popover)menu.hidden=true});communityView.querySelectorAll('[data-post-menu-toggle]').forEach(button=>{if(button!==menuToggle)button.setAttribute('aria-expanded','false')});popover.hidden=expanded;menuToggle.setAttribute('aria-expanded',String(!expanded));return}if(childrenToggle){const children=childrenToggle.nextElementSibling,expanded=childrenToggle.getAttribute('aria-expanded')==='true';childrenToggle.setAttribute('aria-expanded',String(!expanded));children.hidden=expanded;childrenToggle.innerHTML=`<i class="fa-solid fa-chevron-${expanded?'down':'up'}"></i>${expanded?'Ver mais':'Ocultar'} (${children.children.length} ${children.children.length===1?'resposta':'respostas'})`;return}if(edit){const current=post.querySelector(':scope > p')?.textContent||'';openEditor('edit_post',postId,current,()=>openCommunity(id));return}
if(remove){if(!await askConfirmation('Esta publicação e todos os comentários serão excluídos permanentemente.','Excluir publicação'))return;await api('delete_community_post',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:postId})}});post.remove();showChatNotice('Publicação excluída.','Moderação');return}
if(like){const response=await api('toggle_like',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:postId,active:!like.classList.contains('is-active')})}});like.classList.toggle('is-active',response.liked);like.querySelector('i').className=`fa-${response.liked?'solid':'regular'} fa-heart`;like.querySelector('span').textContent=response.count;return}if(comments){const box=post.querySelector('.community-comments');if(!box.hidden){box.hidden=true;return}await refreshCommunityComments(post,postId);return}if(share){const url=new URL(`social.php?post=${postId}#post-${postId}`, location.href).href;if(navigator.share)await navigator.share({title:activeCommunity.nome,url});else{await navigator.clipboard.writeText(url);showChatNotice('Link da publicação copiado.','Compartilhar')}return}if(reply){const replyForm=reply.closest('[data-community-comment]').querySelector(':scope > [data-community-reply-form]');replyForm.hidden=!replyForm.hidden;if(!replyForm.hidden)replyForm.elements.text.focus();return}if(commentLike){const comment=commentLike.closest('[data-community-comment]');const response=await api('toggle_comment_like',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:postId,comment:comment.dataset.communityComment,active:!commentLike.classList.contains('is-active')})}});commentLike.classList.toggle('is-active',response.liked);commentLike.querySelector('i').className=`fa-${response.liked?'solid':'regular'} fa-heart`;commentLike.querySelector('span').textContent=response.count}}catch(error){showChatNotice(error.message,'Não foi possível concluir')}};communityView.onsubmit=async event=>{const commentForm=event.target.closest('[data-community-comment-form],[data-community-reply-form]');if(!commentForm)return;event.preventDefault();const post=commentForm.closest('[data-community-post]'),postId=Number(post.dataset.communityPost),parent=commentForm.matches('[data-community-reply-form]')?Number(commentForm.closest('[data-community-comment]').dataset.communityComment):0,button=commentForm.querySelector('button');button.disabled=true;try{await api('add_comment',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:postId,parent,text:commentForm.elements.text.value})}});await refreshCommunityComments(post,postId)}catch(error){showChatNotice(error.message,'Não foi possível comentar')}finally{button.disabled=false}}}

function scrollMessagesToBottom(smooth=false){requestAnimationFrame(()=>messages.scrollTo({top:messages.scrollHeight,behavior:smooth?'smooth':'auto'}))}
async function openChat(id, title) {
    const revision = ++communityViewRevision;
    closeChatStream();
    wallpaperDialog.close();
    activeCommunity = null;
    activeChat = id;
    communitySeenThrough = 0;
    chatReadThrough = 0;
    clearReply();
    contactLink.hidden = true;
    contactLink.removeAttribute('href');
    wallpaperControl.hidden = true;
    messages.dataset.wallpaper = 'padrao';
    messages.replaceChildren();
    chatTitle.textContent = title;
    setView('chatView');
    history.replaceState({}, '', `chats.php?tab=private&chat=${id}`);

    try {
        const result = await api('messages', {query: {chat:id}});
        if (revision !== communityViewRevision) return;
        result.messages.forEach(message => addMessage(message, false));
        requestAnimationFrame(() => {
            if (activeChat !== id) return;
            messages.scrollTop = messages.scrollHeight;
            void acknowledgeChat();
        });
    } catch (error) {
        if (revision === communityViewRevision) {
            resetConversation();
            showChatNotice(error.message, 'Conversa indisponível');
        }
        return;
    }

    void api('private_chat_info', {query:{chat:id}}).then(info => {
        if (revision !== communityViewRevision) return;
        contactLink.href = `perfil.php?id=${Number(info.contact.id_usuario)}`;
        contactLink.setAttribute('aria-label', `Ver perfil de ${info.contact.nm_usuario}`);
        contactLink.hidden = false;
        messages.dataset.wallpaper = info.wallpaper;
        wallpaperControl.hidden = false;
    }).catch(() => {
        // A conversa continua utilizável enquanto as preferências estiverem indisponíveis.
    });

    source = new EventSource(EVENTS + '?' + new URLSearchParams({chat:id, after:lastMessage()}));
    source.addEventListener('message', event => {
        if (revision === communityViewRevision) addMessage(JSON.parse(event.data), true);
    });
    messageSync = setInterval(async () => {
        if (revision !== communityViewRevision || document.hidden) return;
        try {
            const current = await api('messages', {query:{chat:id}});
            if (revision === communityViewRevision) {
                current.messages.forEach(message => addMessage(message, true));
                void acknowledgeChat();
            }
        } catch {
            // A próxima atualização pode recuperar a conexão.
        }
    }, 8000);
}

function lastMessage() {
    return Number(messages.lastElementChild?.dataset.id || 0);
}

wallpaperControl.addEventListener('click', () => {
    wallpaperSelect.value = messages.dataset.wallpaper;
    wallpaperSample.dataset.wallpaper = wallpaperSelect.value;
    wallpaperStatus.textContent = '';
    wallpaperDialog.showModal();
});
wallpaperSelect.addEventListener('change', () => { wallpaperSample.dataset.wallpaper = wallpaperSelect.value; });
document.getElementById('cancelWallpaper').addEventListener('click', () => wallpaperDialog.close());
wallpaperDialog.addEventListener('click', event => {
    if (event.target === wallpaperDialog) wallpaperDialog.close();
});
wallpaperForm.addEventListener('submit', async event => {
    event.preventDefault();
    const chat = activeChat;
    const submit = wallpaperForm.querySelector('[type="submit"]');
    submit.disabled = true;
    wallpaperStatus.textContent = 'Salvando…';
    try {
        const result = await api('save_chat_wallpaper', {fetch:{
            method:'POST', headers:{'Content-Type':'application/json'},
            body:JSON.stringify({csrf:CSRF, chat, wallpaper:wallpaperSelect.value})
        }});
        if (chat === activeChat) {
            messages.dataset.wallpaper = result.wallpaper;
            wallpaperDialog.close();
        }
    } catch (error) {
        if (chat === activeChat) wallpaperStatus.textContent = error.message;
    } finally {
        submit.disabled = false;
    }
});

function addMessage(message,autoScroll=true){if(Number(message.id_chat)!==activeChat)return;const followScroll=autoScroll&&atChatBottom();let element=messages.querySelector(`[data-id="${message.id_mensagem}"]`);const mine=Number(message.id_usuario)===ME;const quote=message.id_mensagem_resposta?`<button class="message-quote" type="button" data-jump-message="${Number(message.id_mensagem_resposta)}"><strong>${esc(message.resposta_autor||'Mensagem')}</strong><span>${esc(message.resposta_texto||((message.resposta_tipo_anexo&&message.resposta_tipo_anexo!=='nenhum')?'Mídia':'Mensagem indisponível'))}</span></button>`:'';const body=`<div class="message-head">${!mine&&message.foto_perfil?`<img class="message-avatar" src="${esc(urlDaMidiaMobile(message.foto_perfil))}" alt="">`:''}<strong>${esc(message.nm_usuario)}</strong><span class="message-tools"><button type="button" data-reply-message aria-label="Responder mensagem"><i class="fa-solid fa-reply"></i></button>${mine&&message.texto?'<button type="button" data-edit-message aria-label="Editar mensagem"><i class="fa-solid fa-pen"></i></button>':''}</span></div>${quote}${message.anexo_url?(String(message.mime_type||'').startsWith('video/')||/\.(mp4|webm)(?:$|\?)/i.test(message.anexo_url)?`<video class="chat-attachment" controls preload="metadata" src="${esc(urlDaMidiaMobile(message.anexo_url))}"></video>`:`<img class="chat-attachment" src="${esc(urlDaMidiaMobile(message.anexo_url))}" alt="${message.tipo_anexo==='sticker'?'Figurinha':'Imagem enviada'}">`):''}${message.texto?`<p>${esc(message.texto)}</p>`:''}<small class="message-time">${esc(message.criado_em||'')}${message.editado_em?' · editada':''}</small>`;if(element){element.innerHTML=body;return}element=document.createElement('article');element.className='message '+(mine?'is-mine ':'')+(message.tipo_anexo==='sticker'?'is-sticker':'');element.dataset.id=message.id_mensagem;element.dataset.author=message.nm_usuario||'Usuário';element.dataset.text=message.texto||((message.tipo_anexo&&message.tipo_anexo!=='nenhum')?'Mídia':'Mensagem');element.innerHTML=body;const next = Array.from(messages.children).find(item => Number(item.dataset.id) > Number(message.id_mensagem));
messages.insertBefore(element, next || null);
if (followScroll) {
    requestAnimationFrame(() => {
        messages.scrollTop = messages.scrollHeight;
        void acknowledgeChat();
    });
}}
function clearReply(){replyingTo=null;replyPreview.hidden=true;replyAuthor.textContent='';replyText.textContent=''}
messageForm.addEventListener('submit',async event=>{event.preventDefault();if(!activeChat)return;const file=stickerInput.files[0]||imageInput.files[0],formData=new FormData();formData.append('csrf',CSRF);formData.append('chat',activeChat);formData.append('text',messageText.value);formData.append('kind',stickerInput.files[0]?'sticker':'imagem');if(replyingTo)formData.append('reply_to',replyingTo.id);if(file)formData.append('media',file);await api('send',{fetch:{method:'POST',body:formData}});messageText.value='';resizeMessageComposer();imageInput.value='';stickerInput.value='';clearPreview(messagePreview);clearReply();scrollMessagesToBottom(true)});
function resizeMessageComposer(){messageText.style.height='auto';messageText.style.height=Math.min(messageText.scrollHeight,128)+'px'}
messageText.addEventListener('input',resizeMessageComposer);
messageText.addEventListener('keydown',event=>{if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();messageForm.requestSubmit()}});
messages.addEventListener('click',event=>{const jump=event.target.closest('[data-jump-message]');if(jump){const target=messages.querySelector(`[data-id="${jump.dataset.jumpMessage}"]`);if(target){target.scrollIntoView({behavior:'smooth',block:'center'});target.classList.add('is-highlighted');setTimeout(()=>target.classList.remove('is-highlighted'),1400)}return}const reply=event.target.closest('[data-reply-message]');if(reply){const message=reply.closest('[data-id]');replyingTo={id:Number(message.dataset.id),author:message.dataset.author,text:message.dataset.text};replyAuthor.textContent='Respondendo a '+replyingTo.author;replyText.textContent=replyingTo.text;replyPreview.hidden=false;messageText.focus();return}const button=event.target.closest('[data-edit-message]');if(!button)return;const message=button.closest('[data-id]'),current=message.querySelector('p')?.textContent||'';openEditor('edit_message',message.dataset.id,current,result=>{const paragraph=message.querySelector('p');if(paragraph)paragraph.textContent=result.text;message.dataset.text=result.text;const time=message.querySelector('.message-time');if(time&&!time.textContent.includes('editada'))time.textContent+=' · editada'})});
cancelReply.addEventListener('click',clearReply);

function clearPreview(container){container.innerHTML='';container.hidden=true}
function bindPreview(input,container,allowVideo=false,onSelected){input.addEventListener('change',()=>{clearPreview(container);const file=input.files?.[0];if(!file)return;if(file.size>40*1024*1024){input.value='';container.hidden=false;container.textContent='O arquivo excede o limite permitido.';return}const url=URL.createObjectURL(file),isVideo=allowVideo&&file.type.startsWith('video/');container.innerHTML=`${isVideo?`<video src="${url}" controls></video>`:`<img src="${url}" alt="Prévia da mídia selecionada">`}<button type="button" aria-label="Remover mídia"><i class="fa-solid fa-xmark"></i></button>`;container.hidden=false;container.querySelector('button').onclick=()=>{input.value='';URL.revokeObjectURL(url);clearPreview(container)};if(onSelected)onSelected()})}
bindPreview(imageInput,messagePreview,true,()=>{stickerInput.value=''});bindPreview(stickerInput,messagePreview,false,()=>{imageInput.value=''});

globalSearch.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(async()=>{if(globalSearch.value.trim().length<2){searchResults.innerHTML='';return}const result=await api('search',{query:{q:globalSearch.value}});searchResults.innerHTML=[...result.communities.map(community=>`<button class="social-item" type="button" data-search-community="${Number(community.id_comunidade)}" data-member="${community.status === 'ativo' ? '1' : '0'}">${communityAvatar(community)}<span class="social-item__body"><strong>${esc(community.nome)}</strong><small>${community.status === 'ativo' ? 'Abrir comunidade' : 'Participar desta comunidade pública'}</small></span></button>`),...result.users.map(user=>`<div class="social-item social-item--person">${avatar(user.foto_perfil,user.nm_usuario)}<a class="social-item__body social-item__profile-link" href="perfil.php?id=${Number(user.id_usuario)}"><strong>${esc(user.nm_usuario)}</strong><small>@${esc(user.social_handle)}</small><span class="social-item__hint">Ver perfil</span></a>${Number(user.id_usuario)!==ME?`<button class="icon-button social-item__report report-action" type="button" data-report-type="usuario" data-report-id="${Number(user.id_usuario)}" data-report-label="Perfil de ${esc(user.nm_usuario)}" aria-label="Denunciar perfil de ${esc(user.nm_usuario)}" title="Denunciar perfil"><i class="fa-regular fa-flag"></i></button>`:''}<button class="icon-button social-item__chat" type="button" data-search-chat-user="${Number(user.id_usuario)}" data-user-name="${esc(user.nm_usuario)}" aria-label="Iniciar conversa com ${esc(user.nm_usuario)}" title="Iniciar conversa"><i class="fa-solid fa-message"></i></button></div>`)].join('')},250)});
searchResults.addEventListener('click',async event=>{const community=event.target.closest('[data-search-community]'),chatUser=event.target.closest('[data-search-chat-user]');if(community){tab='communities';renderList();const id=Number(community.dataset.searchCommunity);
if (community.dataset.member === '1') {
    await openCommunity(id);
} else if (await askConfirmation('Deseja entrar nesta comunidade pública?', 'Participar da comunidade')) {
    await requestCommunityMembership(id);
}
searchResults.innerHTML='';return}if(chatUser){event.preventDefault();const result=await api('start_private',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,user:chatUser.dataset.searchChatUser})}});tab='private';await overview();renderList();await openChat(result.id,chatUser.dataset.userName);searchResults.innerHTML=''}});
function openEditor(action,id,text,done){editContext={action,id,done};editDialogTitle.textContent=action==='edit_message'?'Editar mensagem':'Editar publicação';editText.value=text;editStatus.textContent='';editDialog.classList.add('is-open');setTimeout(()=>editText.focus(),0)}
editForm.addEventListener('submit',async event=>{event.preventDefault();if(!editContext)return;const submit=event.target.querySelector('[type="submit"]'),payload={csrf:CSRF,text:editText.value};payload[editContext.action==='edit_post'?'post':'message']=editContext.id;submit.disabled=true;editStatus.textContent='Salvando...';try{const result=await api(editContext.action,{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)}}),done=editContext.done;editDialog.classList.remove('is-open');editContext=null;await done(result)}catch(error){editStatus.textContent=error.message}finally{submit.disabled=false}});

<?php if ($canCreate): ?>
createCommunity.addEventListener('click',()=>{communityStatus.textContent='';communityDialog.classList.add('is-open')});bindPreview(communityImage,communityCreatePreview);
communityForm.addEventListener('submit',async event=>{event.preventDefault();const formData=new FormData(event.target);formData.append('csrf',CSRF);communityStatus.textContent='Criando...';try{const result=await api('create_community',{fetch:{method:'POST',body:formData}});event.target.reset();clearPreview(communityCreatePreview);communityDialog.classList.remove('is-open');tab='communities';await overview();await openCommunity(Number(result.id))}catch(error){communityStatus.textContent=error.message}});
<?php endif; ?>

communityManageButton.addEventListener('click',openManagement);bindPreview(manageImage,manageImagePreview);
async function openManagement() {
    if (!activeCommunity?.canModerate) return;
    document.querySelectorAll('[data-owner-only]').forEach(element => { element.hidden = !activeCommunity.canManage; });
    manageDialogTitle.textContent = activeCommunity.canManage ? 'Gerenciar comunidade' : 'Moderar membros';
    membersHelp.textContent = activeCommunity.canManage ? 'Aprove solicitações, atribua papéis ou remova participantes.' : 'Expulse membros comuns da comunidade. Configurações exclusivas do criador.';
    memberView = activeCommunity.canManage ? 'requests' : 'members';
    manageName.value = activeCommunity.nome;
    manageDescription.value = activeCommunity.descricao;
    managePrivate.checked = Number(activeCommunity.privada) === 1;
    manageImage.value = '';
    clearPreview(manageImagePreview);
    manageStatus.textContent = '';
    memberStatus.textContent = '';
    manageDialog.classList.add('is-open');
    await loadMembers();
}
function renderMembers(){document.querySelectorAll('[data-member-view]').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.memberView===memberView)));const owner=Boolean(activeCommunity?.canManage),filtered=communityMembers.filter(member=>memberView==='requests'?member.status==='pendente':member.status!=='pendente');requestCount.textContent=String(communityMembers.filter(member=>member.status==='pendente').length);document.querySelectorAll('[data-member-view]').forEach(button=>{const selected=button.dataset.memberView===memberView;button.classList.toggle('is-active',selected);button.setAttribute('aria-pressed',String(selected));});communityMemberList.innerHTML=filtered.map(member=>{let actions='';if(member.status==='pendente'&&owner)actions=`<button type="button" class="member-action member-action--approve" data-approve-member="${member.id_usuario}">Aprovar</button><button type="button" class="member-action member-action--remove" data-reject-member="${member.id_usuario}">Recusar</button>`;else if(member.papel==='membro')actions=`${owner?`<button type="button" class="member-action member-action--role" data-set-role="moderador" data-user="${member.id_usuario}"><i class="fa-solid fa-shield-halved"></i>Tornar moderador</button>`:''}<button type="button" class="member-action member-action--remove" data-remove-member="${member.id_usuario}">Expulsar</button>`;else if(member.papel==='moderador'&&owner)actions=`<button type="button" class="member-action" data-set-role="membro" data-user="${member.id_usuario}">Remover moderação</button><button type="button" class="member-action member-action--remove" data-remove-member="${member.id_usuario}">Expulsar</button>`;return `<article class="community-member">${avatar(member.foto_perfil,member.nm_usuario,'member-avatar')}<div><strong><a class="member-profile-link" href="perfil.php?id=${Number(member.id_usuario)}">${esc(member.nm_usuario)}</a> ${communityRoleBadge(member.papel)}</strong><small>@${esc(member.social_handle)} · ${esc(member.status)}</small></div><div class="member-actions">${Number(member.id_usuario)!==ME?`<button type="button" class="member-action report-action" data-report-type="usuario" data-report-id="${Number(member.id_usuario)}" data-report-label="Perfil de ${esc(member.nm_usuario)}"><i class="fa-regular fa-flag"></i>Denunciar</button>`:''}${actions}</div></article>`}).join('')||`<div class="social-empty">${memberView==='requests'?'Nenhuma solicitação pendente.':'Nenhum membro nesta lista.'}</div>`}
async function loadMembers(){if(!activeCommunity)return;communityMemberList.innerHTML='<div class="social-empty">Carregando membros...</div>';try{const result=await api('community_members',{query:{community:activeCommunity.id_comunidade}});communityMembers=result.members;renderMembers()}catch(error){communityMemberList.innerHTML=`<div class="ui-alert ui-alert--error">${esc(error.message)}</div>`}}
document.getElementById('deleteCommunityButton').addEventListener('click',async()=>{
 if(!activeCommunity?.canManage)return;
 const id=Number(activeCommunity.id_comunidade);
 if(!await askConfirmation('Esta comunidade, seus membros e todas as postagens serão excluídos permanentemente.','Excluir comunidade'))return;
 const button=document.getElementById('deleteCommunityButton');button.disabled=true;
 try{await api('delete_community',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,community:id})}});manageDialog.classList.remove('is-open');activeCommunity=null;communityView.classList.remove('is-active');await overview();showChatNotice('Comunidade excluída.','Comunidade');}
 catch(error){manageStatus.textContent=error.message}finally{button.disabled=false}
});
manageForm.addEventListener('submit',async event=>{event.preventDefault();if(!activeCommunity)return;const id=Number(activeCommunity.id_comunidade),formData=new FormData(event.target);formData.append('csrf',CSRF);formData.append('community',id);manageStatus.textContent='Salvando...';try{await api('update_community',{fetch:{method:'POST',body:formData}});await overview();await openCommunity(id);manageDialog.classList.add('is-open');manageStatus.textContent='Informações atualizadas.'}catch(error){manageStatus.textContent=error.message}});
let memberSearchTimer=null;
memberHandle.addEventListener('input',()=>{memberUserId.value='';clearTimeout(memberSearchTimer);const query=memberHandle.value.trim();if(query.length<2&&!/^\d+$/.test(query)){memberSearchResults.innerHTML='';return}memberSearchTimer=setTimeout(async()=>{memberSearchResults.innerHTML='<div class="member-search-message">Pesquisando...</div>';try{const result=await api('community_member_search',{query:{community:activeCommunity.id_comunidade,q:query}});memberSearchResults.innerHTML=result.users.length?result.users.map(user=>`<button type="button" class="member-search-result" data-member-result="${Number(user.id_usuario)}" data-member-name="${esc(user.nm_usuario)}">${avatar(user.foto_perfil,user.nm_usuario,'member-avatar')}<span><strong>${esc(user.nm_usuario)}</strong><small>@${esc(user.social_handle||'sem-id')}</small></span></button>`).join(''):'<div class="member-search-message">Nenhum usuário encontrado.</div>'}catch(error){memberSearchResults.innerHTML=`<div class="member-search-message">${esc(error.message)}</div>`}},250)});
memberSearchResults.addEventListener('click',event=>{const result=event.target.closest('[data-member-result]');if(!result)return;memberUserId.value=result.dataset.memberResult;memberHandle.value=result.dataset.memberName;memberSearchResults.innerHTML='';memberStatus.textContent=`${result.dataset.memberName} selecionado.`});
memberAddForm.addEventListener('submit',async event=>{event.preventDefault();memberStatus.textContent='Adicionando...';try{await api('add_community_member',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,community:activeCommunity.id_comunidade,user:Number(memberUserId.value||0),query:memberHandle.value})}});event.target.reset();memberUserId.value='';memberSearchResults.innerHTML='';memberStatus.textContent='Membro adicionado.';await loadMembers()}catch(error){memberStatus.textContent=error.message}});
document.querySelector('.member-view-tabs').addEventListener('click',event=>{const button=event.target.closest('[data-member-view]');if(!button)return;memberView=button.dataset.memberView;renderMembers()});
communityMemberList.addEventListener('click',async event=>{const approve=event.target.closest('[data-approve-member]'),reject=event.target.closest('[data-reject-member]'),remove=event.target.closest('[data-remove-member]'),roleButton=event.target.closest('[data-set-role]');if(!approve&&!reject&&!remove&&!roleButton)return;const action=roleButton?'set_community_role':approve?'approve_community_member':reject?'reject_community_member':'remove_community_member',user=Number(roleButton?roleButton.dataset.user:approve?approve.dataset.approveMember:reject?reject.dataset.rejectMember:remove.dataset.removeMember);if((reject||remove)&&!await askConfirmation(reject?'Recusar esta solicitação de entrada?':'Expulsar este usuário da comunidade?',reject?'Recusar solicitação':'Expulsar membro'))return;const buttons=event.target.closest('.member-actions')?.querySelectorAll('button')||[];buttons.forEach(button=>button.disabled=true);memberStatus.textContent='Processando...';try{const payload={csrf:CSRF,community:activeCommunity.id_comunidade,user};if(roleButton)payload.role=roleButton.dataset.setRole;const result=await api(action,{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)}});memberStatus.textContent=result.message;await loadMembers();await overview()}catch(error){memberStatus.textContent=error.message;buttons.forEach(button=>button.disabled=false)}});
document.addEventListener('click',event=>{const close=event.target.closest('[data-close]');if(close)close.closest('.social-dialog')?.classList.remove('is-open');if(event.target.classList.contains('social-dialog'))event.target.classList.remove('is-open')});
document.addEventListener('keydown',event=>{if(event.key==='Escape'){if(confirmDialog.classList.contains('is-open'))closeConfirmation(false);document.querySelectorAll('.social-dialog.is-open').forEach(dialog=>dialog.classList.remove('is-open'))}});
overview();
</script>
<script>
const baseCommunityCommentTree=communityCommentTree;communityCommentTree=comments=>{let html=baseCommunityCommentTree(comments);comments.forEach(comment=>{const marker=`<article class="community-comment" data-community-comment="${Number(comment.id_comentario)}"`;const start=html.indexOf(marker);if(start<0)return;const header=html.indexOf('<header>',start);if(header<0)return;const avatar=comment.foto_perfil?`<span class="comment-avatar"><img src="${esc(comment.foto_perfil)}" alt="Foto de ${esc(comment.nm_usuario)}"></span>`:`<span class="comment-avatar" aria-hidden="true">${esc((comment.nm_usuario||'U')[0])}</span>`;html=html.slice(0,header+8)+avatar+html.slice(header+8)});const template=document.createElement('template');template.innerHTML=html;template.content.querySelectorAll('.community-comment-children .report-action').forEach(button=>{button.innerHTML='<i class="fa-regular fa-flag"></i>Denunciar resposta';button.title='Denunciar esta resposta'});return template.innerHTML};
</script>
<script src="../static/js/report-modal.js?v=83"></script>
<script>window.LibrasHubReports.init({api:'ajax/social_api.php',csrf:CSRF});</script>
<script src="../static/js/acessibility.js?v=82" defer></script>
<script src="../static/js/accessible-dialogs.js?v=2" defer></script>
<?php require __DIR__ . '/partials/hand-talk.php'; ?>
</body>
</html>
