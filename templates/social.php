<?php
session_start();
require_once __DIR__.'/configs/config.php';
require_once __DIR__.'/configs/social_schema.php';
if (empty($_SESSION['usuario_id'])) { header('Location: Login.php?redirect=social.php'); exit; }
ensureSocialSchema($pdo);
$uid=(int)$_SESSION['usuario_id'];
$s=$pdo->prepare('SELECT nm_usuario,foto_perfil,tp_usuario,is_community_user FROM usuario WHERE id_usuario=?');
$s->execute([$uid]); $me=$s->fetch();
if(!$me){session_destroy();header('Location: Login.php');exit;}
$_SESSION['usuario_nome']=$me['nm_usuario']; $_SESSION['usuario_tipo']=$me['tp_usuario'];
if(empty($_SESSION['social_csrf']))$_SESSION['social_csrf']=bin2hex(random_bytes(24));
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Para você | LibrasHub</title><link rel="icon" href="../static/images/librashub-logo.png">
<link rel="stylesheet" href="../static/css/style.css?v=80"><link rel="stylesheet" href="../static/css/app-shell.css?v=80"><link rel="stylesheet" href="../static/css/sidebar.css"><link rel="stylesheet" href="../static/css/social-feed.css?v=69"><link rel="stylesheet" href="../static/css/social-interactions.css?v=69"><link rel="stylesheet" href="../static/css/report-modal.css?v=69"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"><link rel="stylesheet" href="../static/css/layout.css?v=82"><link rel="stylesheet" href="../static/css/social-discovery.css">
</head>
<body class="app-shell app-dashboard social-feed-page">
<?php $sidebarId='sidebarMenu';include __DIR__.'/partials/sidebar.php';?>
<main class="content" id="conteudo-principal"><div class="feed-shell">
    <header class="feed-header"><div><span class="ui-eyebrow"><i class="fa-solid fa-earth-americas"></i> Social</span><h1 id="feedTitle">Para você</h1><p id="feedDescription">Publicações de toda a comunidade LibrasHub.</p></div>
      <nav class="feed-tabs" role="tablist" aria-label="Filtros do feed"><button class="feed-tab is-active" type="button" role="tab" aria-selected="true" data-feed-mode="public">Para você</button><button class="feed-tab" type="button" role="tab" aria-selected="false" data-feed-mode="following">Seguindo <span class="activity-count" data-activity-total="following" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span></button></nav>
    </header>
  <aside class="feed-shortcuts" aria-label="Atalhos do Social">
    <section class="ui-card shortcut-card people-finder" aria-labelledby="peopleFinderTitle">
      <h2 id="peopleFinderTitle">Encontrar pessoas</h2>
      <p>Busque por nome ou @ID para abrir o perfil, seguir e ver as publicações.</p>
      <label class="sr-only" for="peopleSearch">Buscar pessoas</label>
      <div class="people-search-field"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input id="peopleSearch" type="search" autocomplete="off" placeholder="Nome ou @ID"></div>
      <div id="peopleSearchResults" class="people-search-results" aria-live="polite"></div>
    </section>
    <section class="ui-card shortcut-card"><h2>Conversas</h2><p>Acesse suas comunidades e mensagens privadas.</p><a href="chats.php?tab=private" class="shortcut-link"><i class="fa-solid fa-message"></i><span><strong>Chats privados</strong><small>Conversas individuais</small></span><span class="activity-count" data-activity-total="private" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span><i class="fa-solid fa-chevron-right"></i></a><a href="chats.php?tab=communities" class="shortcut-link"><i class="fa-solid fa-users"></i><span><strong>Comunidades</strong><small>Públicas e privadas</small></span><span class="activity-count" data-activity-total="communities" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span><i class="fa-solid fa-chevron-right"></i></a></section>

    <section class="ui-card shortcut-card"><h2>Descobrir</h2><a href="locais.php" class="shortcut-link"><i class="fa-solid fa-map-location-dot"></i><span><strong>Locais acessíveis</strong><small>Mapa e avaliações</small></span><i class="fa-solid fa-chevron-right"></i></a></section>
  </aside>
  <section class="feed-column" aria-labelledby="feedTitle">
    <form class="feed-composer ui-card" id="postForm" enctype="multipart/form-data">
      <div class="feed-avatar"><?php if (!empty($me['foto_perfil'])): ?><img src="<?= htmlspecialchars((string)$me['foto_perfil']) ?>" alt="Sua foto de perfil"><?php else: ?><span aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($me['nm_usuario'],0,1))) ?></span><?php endif; ?></div>
      <div class="feed-composer__body"><label class="sr-only" for="postText">Criar publicação</label><textarea id="postText" name="text" maxlength="4000" placeholder="O que você quer compartilhar?"></textarea>
        <div id="mediaPreview" class="feed-media-preview"></div><div class="feed-composer__actions"><label class="feed-media-button" for="postMedia"><i class="fa-regular fa-image"></i><span>Foto ou vídeo</span></label><input id="postMedia" name="media" type="file" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" hidden><span id="postStatus" role="status"></span><button class="ui-button" type="submit">Publicar</button></div>
      </div>
    </form>
    <div id="feedList" class="feed-list" aria-live="polite"></div>
    <button class="ui-button ui-button--secondary feed-more" id="loadMore" type="button" hidden>Ver mais</button>
  </section>
</div></main>
<div class="feed-dialog" id="postEditDialog" role="dialog" aria-modal="true" aria-labelledby="postEditTitle" hidden>
  <form class="feed-dialog__card ui-card" id="postEditForm"><header><h2 id="postEditTitle">Editar publicação</h2><button type="button" data-dialog-close aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></header><label for="postEditText">Texto da publicação</label><textarea id="postEditText" maxlength="4000"></textarea><p id="postEditStatus" role="status"></p><footer><button class="ui-button ui-button--secondary" type="button" data-dialog-close>Cancelar</button><button class="ui-button" type="submit">Salvar alterações</button></footer></form>
</div>
<div class="feed-dialog" id="noticeDialog" role="dialog" aria-modal="true" aria-labelledby="noticeTitle" hidden>
  <div class="feed-dialog__card feed-dialog__card--notice ui-card"><header><h2 id="noticeTitle">LibrasHub</h2><button type="button" data-dialog-close aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></header><p id="noticeMessage"></p><footer><button class="ui-button" type="button" data-dialog-close>Entendi</button></footer></div>
</div>
<script>
const API='ajax/social_api.php',CSRF=<?= json_encode($_SESSION['social_csrf']) ?>,ME=<?= $uid ?>;let oldest=0, feedRequest=null, editingPost=null, feedMode='public';
const visibleFeedPosts = new Set();
function acknowledgeFeedPosts() {
    if (document.hidden || !visibleFeedPosts.size) return;
    const posts = Array.from(visibleFeedPosts).slice(0, 100);
    posts.forEach(id => visibleFeedPosts.delete(id));
    void window.LibrasHubActivity?.mark('read_posts', {posts}, CSRF).then(success => {
        if (!success) posts.forEach(id => visibleFeedPosts.add(id));
    }).catch(() => posts.forEach(id => visibleFeedPosts.add(id)));
}

function acknowledgeLoadedFeed(posts) {
    posts.forEach(post => visibleFeedPosts.add(Number(post.id_post)));
    acknowledgeFeedPosts();
}

document.addEventListener('visibilitychange', acknowledgeFeedPosts);
const loadMore = document.getElementById('loadMore');
const peopleSearch=document.getElementById('peopleSearch'),peopleSearchResults=document.getElementById('peopleSearchResults');
const esc=s=>String(s??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
const avatarHtml=(photo,name)=>photo?`<div class="feed-avatar"><img src="${esc(urlDaMidiaMobile(photo))}" alt="Foto de perfil de ${esc(name)}"></div>`:`<div class="feed-avatar" aria-hidden="true">${esc(name?.[0]||'U')}</div>`;
async function api(action,opt={}){const url=API+'?'+new URLSearchParams({action,...(opt.query||{})}),r=await fetch(url,opt.fetch),j=await r.json().catch(()=>({ok:false,message:'Resposta inválida.'}));if(!r.ok||!j.ok)throw new Error(j.message||'Falha na operação.');return j}
function urlDaMidiaMobile(valor){
  const original=String(valor||'').trim(); if(!original)return '';
  let decoded=original; try{decoded=decodeURIComponent(original)}catch(_){}
  const match=decoded.match(/(?:^|\/)static\/uploads\/((?:[a-z0-9_-]+\/)*[a-z0-9_.-]+\.(?:jpg|jpeg|png|webp|gif|mp4|webm))(?=$|[?#])/i)||decoded.match(/[?&]file=((?:social|avatars|profiles|locais)\/(?:[a-z0-9_-]+\/)*[a-z0-9_.-]+\.(?:jpg|jpeg|png|webp|gif|mp4|webm))(?=$|[&#])/i);
  return match?'../static/uploads/'+match[1]:original;
}
function mediaHtml(p){const primary=p.midia_url?(p.midia_tipo==='video'?`<video class="feed-media" controls preload="metadata"><source src="${esc(urlDaMidiaMobile(p.midia_url))}"></video>`:`<img class="feed-media" src="${esc(urlDaMidiaMobile(p.midia_url))}" alt="Mídia" loading="lazy">`):'';const attachments=(p.anexos||[]).filter(f=>f.caminho!==p.midia_url).map(f=>{const src=esc(urlDaMidiaMobile(f.caminho)),name=esc(f.nome_arquivo||'Anexo');return f.mime_type?.startsWith('image/')?`<img class="feed-media" src="${src}" alt="${name}" loading="lazy">`:f.mime_type?.startsWith('video/')?`<video class="feed-media" controls preload="metadata" src="${src}"></video>`:`<a href="${src}" target="_blank" rel="noopener noreferrer" download>${name}</a>`}).join('');return primary+attachments;}
function postHtml(p){const community=p.comunidade_nome?`<span class="feed-community-context"><i class="fa-solid fa-users"></i>${esc(p.comunidade_nome)}</span>`:'';return `<article class="feed-post ui-card" id="post-${p.id_post}" data-post="${p.id_post}"><header>${avatarHtml(p.foto_perfil,p.nm_usuario)}<div><a class="feed-user-link" href="perfil.php?id=${Number(p.id_usuario)}"><strong>${esc(p.nm_usuario)}</strong></a>${Number(p.is_community_user)?'<span class="community-badge"><i class="fa-solid fa-certificate"></i>Comunitário</span>':''}${community}<time>${esc(p.criado_em)}${p.editado_em?' · editado':''}</time></div></header>${p.conteudo?`<p class="feed-post__text">${esc(p.conteudo)}</p>`:''}${mediaHtml(p)}<footer><button type="button" data-like class="feed-action ${Number(p.curtiu)?'is-active':''}" aria-label="Curtir"><i class="fa-${Number(p.curtiu)?'solid':'regular'} fa-heart"></i><span>${Number(p.total_curtidas)}</span></button><button type="button" data-comments class="feed-action"><i class="fa-regular fa-comment"></i><span>${Number(p.total_comentarios)}</span></button>${Number(p.id_usuario)===ME?'<button type="button" data-edit class="feed-action"><i class="fa-regular fa-pen-to-square"></i><span>Editar</span></button>':`<button type="button" class="feed-action report-action" data-report-type="post" data-report-id="${Number(p.id_post)}" data-report-label="Publicação de ${esc(p.nm_usuario)}" data-report-source="${esc(location.pathname)}#post-${Number(p.id_post)}"><i class="fa-regular fa-flag"></i><span>Denunciar</span></button>`}<button type="button" data-share class="feed-action"><i class="fa-solid fa-arrow-up-from-bracket"></i><span>Compartilhar</span></button></footer><section class="feed-comments" hidden></section></article>`}
async function load(reset = false) {
    if (feedRequest && !reset) return;
    feedRequest?.abort();
    const request = new AbortController();
    feedRequest = request;
    const mode = feedMode;
    const cursor = reset ? 0 : oldest;
    loadMore.disabled = true;
    loadMore.textContent = 'Carregando…';
    if (reset) { visibleFeedPosts.clear(); oldest = 0; feedList.replaceChildren(); loadMore.hidden = true; }
    try {
        const action = mode === 'following' ? 'feed_unified' : 'feed_public';
        const result = await api(action, {
            query: cursor ? {before: cursor} : {},
            fetch: {signal: request.signal}
        });
        if (feedRequest !== request) return;
        feedList.querySelector('[data-feed-error]')?.remove();
        feedList.insertAdjacentHTML('beforeend', result.posts.map(postHtml).join(''));
        acknowledgeLoadedFeed(result.posts);
        if (!feedList.children.length) {
            const empty = document.createElement('p');
            empty.className = 'feed-empty ui-card';
            empty.textContent = mode === 'following'
                ? 'Siga pessoas ou participe de comunidades para ver publicações aqui.'
                : 'Ainda não há publicações.';
            feedList.append(empty);
        }
        if (result.posts.length) oldest = Number(result.posts.at(-1).id_post);
        loadMore.textContent = 'Ver mais';
        loadMore.hidden = !result.has_more;
    } catch (error) {
        if (feedRequest !== request || error.name === 'AbortError') return;
        feedList.querySelector('[data-feed-error]')?.remove();
        const message = document.createElement('p');
        message.className = 'ui-alert ui-alert--error';
        message.dataset.feedError = '';
        message.setAttribute('role', 'alert');
        message.textContent = error.message;
        feedList.append(message);
        loadMore.textContent = 'Tentar novamente';
        loadMore.hidden = false;
    } finally {
        if (feedRequest === request) {
            feedRequest = null;
            loadMore.disabled = false;
        }
    }
}

document.querySelectorAll('[data-feed-mode]').forEach(tab=>tab.addEventListener('click',async()=>{if(feedMode===tab.dataset.feedMode){if(feedMode==='following'&&window.LibrasHubActivity?.total('following'))await load(true);return;}feedMode=tab.dataset.feedMode;document.querySelectorAll('[data-feed-mode]').forEach(item=>{const active=item===tab;item.classList.toggle('is-active',active);item.setAttribute('aria-selected',String(active))});feedTitle.textContent=feedMode==='following'?'Seguindo':'Para você';feedDescription.textContent=feedMode==='following'?'Publicações das pessoas que você segue.':'Publicações de toda a comunidade LibrasHub.';await load(true)}));
postMedia.onchange=()=>{mediaPreview.innerHTML='';const f=postMedia.files[0];if(!f)return;const url=URL.createObjectURL(f);mediaPreview.innerHTML=f.type.startsWith('video/')?`<video src="${url}" controls></video>`:`<img src="${url}" alt="Prévia da mídia">`};
postForm.onsubmit=async e=>{e.preventDefault();postStatus.textContent='Publicando...';const fd=new FormData(e.target);fd.append('csrf',CSRF);try{await api('create_public_post',{fetch:{method:'POST',body:fd}});e.target.reset();mediaPreview.innerHTML='';postStatus.textContent='Publicado.';await load(true)}catch(x){postStatus.textContent=x.message}};
function showNotice(message,title='LibrasHub'){noticeTitle.textContent=title;noticeMessage.textContent=message;noticeDialog.hidden=false}
function closeDialog(dialog){dialog.hidden=true}
document.addEventListener('click',event=>{const close=event.target.closest('[data-dialog-close]');if(close)closeDialog(close.closest('.feed-dialog'));if(event.target.classList.contains('feed-dialog'))closeDialog(event.target)});
postEditForm.onsubmit=async event=>{event.preventDefault();if(!editingPost)return;const submit=event.submitter;submit.disabled=true;postEditStatus.textContent='Salvando...';try{await api('edit_post',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:editingPost.id,text:postEditText.value})}});closeDialog(postEditDialog);editingPost=null;await load(true);showNotice('Publicação atualizada com sucesso.','Alteração salva')}catch(error){postEditStatus.textContent=error.message}finally{submit.disabled=false}};
feedList.onclick=async e=>{const post=e.target.closest('[data-post]');if(!post)return;const id=post.dataset.post,like=e.target.closest('[data-like]'),comments=e.target.closest('[data-comments]'),edit=e.target.closest('[data-edit]'),share=e.target.closest('[data-share]');try{if(like){const j=await api('toggle_like',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:id,active:!like.classList.contains('is-active')})}});like.classList.toggle('is-active',j.liked);like.querySelector('i').className=`fa-${j.liked?'solid':'regular'} fa-heart`;like.querySelector('span').textContent=j.count}if(comments){await openComments(post,id)}if(edit){editingPost={id,post};postEditText.value=post.querySelector('.feed-post__text')?.textContent||'';postEditStatus.textContent='';postEditDialog.hidden=false;setTimeout(()=>postEditText.focus(),0)}if(share){const url=location.origin+location.pathname+'#post-'+id;if(navigator.share)await navigator.share({title:'LibrasHub Social',url});else{await navigator.clipboard.writeText(url);showNotice('Link da publicação copiado.','Compartilhar')}}}catch(x){showNotice(x.message,'Não foi possível concluir')}};
function commentTree(comments,postId){const grouped=new Map();comments.forEach(comment=>{const parent=Number(comment.id_comentario_pai)||0;if(!grouped.has(parent))grouped.set(parent,[]);grouped.get(parent).push(comment)});const render=(comment,depth=0)=>{const children=grouped.get(Number(comment.id_comentario))||[],childHtml=children.map(child=>render(child,depth+1)).join('');return `<article class="feed-comment" data-comment="${Number(comment.id_comentario)}" style="--comment-depth:${Math.min(depth,6)}"><header><a class="feed-user-link" href="perfil.php?id=${Number(comment.id_usuario)}"><strong>${esc(comment.nm_usuario)}</strong></a><time>${esc(comment.criado_em)}</time></header><p>${esc(comment.conteudo)}</p><div class="comment-actions"><button type="button" data-comment-like class="${Number(comment.curtiu)?'is-active':''}"><i class="fa-${Number(comment.curtiu)?'solid':'regular'} fa-heart"></i><span>${Number(comment.total_curtidas)}</span></button><button type="button" data-comment-reply><i class="fa-solid fa-reply"></i>Responder</button>${Number(comment.id_usuario)!==ME?`<button type="button" class="report-action" data-report-type="comentario" data-report-id="${Number(comment.id_comentario)}" data-report-label="Resposta de ${esc(comment.nm_usuario)}" data-report-source="${esc(location.pathname)}#post-${Number(postId)}"><i class="fa-regular fa-flag"></i>Denunciar</button>`:''}</div><form data-reply-form hidden><input name="text" maxlength="1200" placeholder="Responder a ${esc(comment.nm_usuario)}" required><button class="ui-button" aria-label="Enviar resposta"><i class="fa-solid fa-paper-plane"></i></button></form>${children.length?`<button type="button" class="comment-children-toggle" data-comment-children aria-expanded="false"><i class="fa-solid fa-chevron-down"></i>Ver mais (${children.length} ${children.length===1?'resposta':'respostas'})</button><div class="comment-children" hidden>${childHtml}</div>`:''}</article>`};return (grouped.get(0)||[]).map(comment=>render(comment)).join('')}
async function refreshComments(post,id){const box=post.querySelector('.feed-comments'),j=await api('comments',{query:{post:id}});box.innerHTML=`<div class="comment-list">${commentTree(j.comments,id)||'<p>Nenhum comentário ainda.</p>'}</div><form data-comment-form><input name="text" maxlength="1200" placeholder="Escreva um comentário" required><button class="ui-button" aria-label="Enviar comentário"><i class="fa-solid fa-paper-plane"></i></button></form>`;box.hidden=false;box.onclick=async event=>{const toggle=event.target.closest('[data-comment-children]');if(toggle){const children=toggle.nextElementSibling,expanded=toggle.getAttribute('aria-expanded')==='true';toggle.setAttribute('aria-expanded',String(!expanded));children.hidden=expanded;toggle.innerHTML=`<i class="fa-solid fa-chevron-${expanded?'down':'up'}"></i>${expanded?'Ver mais':'Ocultar'} (${children.children.length} ${children.children.length===1?'resposta':'respostas'})`;return}const comment=event.target.closest('[data-comment]');if(!comment)return;const reply=event.target.closest('[data-comment-reply]'),like=event.target.closest('[data-comment-like]');if(reply){const form=comment.querySelector(':scope > [data-reply-form]');form.hidden=!form.hidden;if(!form.hidden)form.elements.text.focus()}if(like){try{const result=await api('toggle_comment_like',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:id,comment:comment.dataset.comment,active:!like.classList.contains('is-active')})}});like.classList.toggle('is-active',result.liked);like.querySelector('i').className=`fa-${result.liked?'solid':'regular'} fa-heart`;like.querySelector('span').textContent=result.count}catch(error){showNotice(error.message,'Não foi possível curtir')}}};box.onsubmit=async event=>{const form=event.target.closest('[data-comment-form],[data-reply-form]');if(!form)return;event.preventDefault();const parent=form.matches('[data-reply-form]')?form.closest('[data-comment]').dataset.comment:0;const button=form.querySelector('button');button.disabled=true;try{await api('add_comment',{fetch:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:CSRF,post:id,parent,text:form.elements.text.value})}});await refreshComments(post,id);post.querySelector('[data-comments] span').textContent=j.comments.length+1}catch(error){showNotice(error.message,'Não foi possível comentar')}finally{button.disabled=false}}}
async function openComments(post,id){const box=post.querySelector('.feed-comments');if(!box.hidden){box.hidden=true;return}await refreshComments(post,id)}
let peopleSearchTimer=null;
peopleSearch?.addEventListener('input',()=>{clearTimeout(peopleSearchTimer);peopleSearchTimer=setTimeout(async()=>{const query=peopleSearch.value.trim();if(query.length<2){peopleSearchResults.innerHTML='';return}peopleSearchResults.innerHTML='<p class="people-search-status">Buscando...</p>';try{const result=await api('search',{query:{q:query}});const users=result.users||[];peopleSearchResults.innerHTML=users.length?users.map(user=>`<div class="people-result-row"><a class="people-result" href="perfil.php?id=${Number(user.id_usuario)}">${avatarHtml(user.foto_perfil,user.nm_usuario)}<span><strong>${esc(user.nm_usuario)}</strong><small>@${esc(user.social_handle||('u'+user.id_usuario))}</small></span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>${Number(user.id_usuario)!==ME?`<button type="button" class="people-result-report report-action" data-report-type="usuario" data-report-id="${Number(user.id_usuario)}" data-report-label="Perfil de ${esc(user.nm_usuario)}" aria-label="Denunciar perfil de ${esc(user.nm_usuario)}" title="Denunciar perfil"><i class="fa-regular fa-flag" aria-hidden="true"></i></button>`:''}</div>`).join(''):'<p class="people-search-status">Nenhuma pessoa encontrada.</p>'}catch(error){peopleSearchResults.innerHTML=`<p class="people-search-status">${esc(error.message)}</p>`}},250)});
loadMore.addEventListener('click', () => load());
const directPost = Number(new URLSearchParams(location.search).get('post'));
if (Number.isSafeInteger(directPost) && directPost > 0) {
    feedTitle.textContent = 'Publicação';
    feedDescription.textContent = '';
    document.querySelector('.feed-tabs').innerHTML = '<a class="ui-button ui-button--secondary" href="social.php">Voltar para o feed</a>';
    postForm.hidden = true;
    api('post_detail', {query: {post: directPost}}).then(async result => {
        if (!result.posts.length) throw new Error('Publicação indisponível.');
        feedList.innerHTML = result.posts.map(postHtml).join('');
        acknowledgeLoadedFeed(result.posts);
        const post = document.getElementById('post-' + directPost);
        if (new URLSearchParams(location.search).has('comentario')) await refreshComments(post, directPost);
        post.tabIndex = -1;
        post.focus();
    }).catch(error => {
        feedList.innerHTML = '<p class="ui-alert ui-alert--error" role="alert">' + esc(error.message) + '</p>';
    });
} else load();
</script><script>
const baseCommentTree=commentTree;commentTree=(comments,postId)=>{let html=baseCommentTree(comments,postId);comments.forEach(comment=>{const marker=`<article class="feed-comment" data-comment="${Number(comment.id_comentario)}"`;const start=html.indexOf(marker);if(start<0)return;const header=html.indexOf('<header>',start);if(header<0)return;const avatar=comment.foto_perfil?`<span class="comment-avatar"><img src="${esc(comment.foto_perfil)}" alt="Foto de ${esc(comment.nm_usuario)}"></span>`:`<span class="comment-avatar" aria-hidden="true">${esc((comment.nm_usuario||'U')[0])}</span>`;html=html.slice(0,header+8)+avatar+html.slice(header+8)});const template=document.createElement('template');template.innerHTML=html;template.content.querySelectorAll('.comment-children .report-action').forEach(button=>{button.innerHTML='<i class="fa-regular fa-flag"></i>Denunciar resposta';button.title='Denunciar esta resposta'});return template.innerHTML};
</script><script src="../static/js/report-modal.js?v=71"></script><script>window.LibrasHubReports.init({api:'ajax/social_api.php',csrf:CSRF});</script><script src="../static/js/acessibility.js?v=82" defer></script><?php require __DIR__ . '/partials/hand-talk.php'; ?>
</body></html>
