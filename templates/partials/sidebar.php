<?php
$sidebarId = $sidebarId ?? 'sidebarMenu';
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'home.php');
$isAuthenticated = !empty($_SESSION['usuario_id']);
$navigation = [
    'Tradução' => [
        ['leitor.php', 'video', 'Leitor', 'leitor'],
        ['upload.php', 'upload', 'Upload', 'upload'],
    ],
    'Outros' => [
        ['ajuda.php', 'circle-question', 'Ajuda', 'ajuda'],
    ],
];
if ($isAuthenticated) {
    $navigation['Tradução'][] = ['historico.php', 'clock-rotate-left', 'Histórico', 'historico'];
    $navigation['Social'] = [
        ['social.php', 'house', 'Principal', 'social'],
        ['chats.php?tab=communities', 'users', 'Comunidades', 'communities'],
        ['chats.php?tab=private', 'message', 'Chats Privado', 'private'],
    ];
    array_unshift($navigation['Outros'], ['locais.php', 'location-dot', 'Locais acessíveis', 'locais']);
    $others = $navigation['Outros'];
    unset($navigation['Outros']);
    $navigation['Outros'] = $others;
}
if ($isAuthenticated && strcasecmp(trim((string) ($_SESSION['usuario_tipo'] ?? '')), 'Administrador') === 0) {
    $navigation['Administração'] = [
        ['admin.php', 'shield-halved', 'Painel de administração', 'admin'],
    ];
}
$activePage = $currentPage === 'chats.php'
    ? 'chats.php?tab=' . (($_GET['tab'] ?? '') === 'private' ? 'private' : 'communities')
    : $currentPage;
?>
<link rel="stylesheet" href="../static/css/sidebar-viewport.css">
<?php if ($isAuthenticated): ?>
  <link rel="stylesheet" href="../static/css/social-activity.css">
<?php endif; ?>
<aside class="sidebar unified-sidebar" id="<?= htmlspecialchars($sidebarId) ?>" aria-label="Navegação principal" <?= $isAuthenticated ? 'data-social-activity-api="ajax/social_api.php"' : '' ?>>
  <div class="sidebar-top">
    <a class="logo" href="home.php" aria-label="LibrasHub — início">
      <img src="../static/images/librashub-logo.png" alt="" class="logo-img">
      <span class="librashub-wordmark"><span>Libras</span><span>Hub</span></span>
    </a>
    <nav class="sidebar-nav" aria-label="Menu principal">
      <?php foreach ($navigation as $group => $items): ?>
        <div class="sidebar-group" role="group" aria-label="<?= $group ?>">
          <p class="sidebar-group-title" aria-hidden="true"><?= $group ?></p>
          <?php foreach ($items as [$href,$icon,$label,$key]): ?>
            <a class="nav-item <?= $activePage === $href ? 'active' : '' ?>" href="<?= $href ?>" data-page="<?= $key ?>" <?= $activePage === $href ? 'aria-current="page"' : '' ?>>
              <span class="nav-icon"><i class="fa-solid fa-<?= $icon ?>" aria-hidden="true"></i></span>
              <span><?= $label ?></span>
              <?php $activityKey = ['social' => 'following', 'private' => 'private', 'communities' => 'communities'][$key] ?? null; ?>
              <?php if ($activityKey): ?>
                <span class="activity-count" data-activity-total="<?= $activityKey ?>" hidden><span aria-hidden="true"></span><span class="activity-count-label"></span></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
  </div>
  <div class="sidebar-bottom">
    <?php if ($isAuthenticated): ?>
      <a class="nav-item <?= $currentPage === 'configuracoes.php' ? 'active' : '' ?>" href="configuracoes.php" data-page="configuracoes"><span class="nav-icon"><i class="fa-solid fa-gear" aria-hidden="true"></i></span><span>Configurações</span></a>
      <a class="nav-item <?= $currentPage === 'perfil.php' || $currentPage === 'usuario.php' ? 'active' : '' ?>" href="perfil.php" data-page="perfil" <?= $currentPage === 'perfil.php' || $currentPage === 'usuario.php' ? 'aria-current="page"' : '' ?>><span class="nav-icon"><i class="fa-solid fa-user" aria-hidden="true"></i></span><span>Perfil</span></a>
    <?php else: ?>
      <a class="nav-item" href="Login.php"><span class="nav-icon"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i></span><span>Entrar</span></a>
    <?php endif; ?>
  </div>
</aside>
<button class="sidebar-toggle" type="button" aria-label="Abrir menu" aria-controls="<?= htmlspecialchars($sidebarId) ?>" aria-expanded="false">
  <i class="fa-solid fa-bars" aria-hidden="true"></i><span>Menu</span>
</button>
<button class="sidebar-backdrop" type="button" aria-label="Fechar menu" tabindex="-1"></button>
<script>
document.addEventListener('DOMContentLoaded',()=>{const sidebar=document.getElementById(<?= json_encode($sidebarId) ?>),toggle=document.querySelector('.sidebar-toggle'),backdrop=document.querySelector('.sidebar-backdrop');if(!sidebar||!toggle||!backdrop)return;const setOpen=open=>{sidebar.classList.toggle('open',open);backdrop.classList.toggle('open',open);document.body.classList.toggle('sidebar-open',open);toggle.setAttribute('aria-expanded',String(open));toggle.setAttribute('aria-label',open?'Fechar menu':'Abrir menu');toggle.querySelector('i').className=open?'fa-solid fa-xmark':'fa-solid fa-bars'};toggle.addEventListener('click',()=>setOpen(!sidebar.classList.contains('open')));backdrop.addEventListener('click',()=>setOpen(false));sidebar.addEventListener('click',e=>{if(e.target.closest('a')&&matchMedia('(max-width: 900px)').matches)setOpen(false)});document.addEventListener('keydown',e=>{if(e.key==='Escape')setOpen(false)});matchMedia('(min-width: 901px)').addEventListener('change',e=>{if(e.matches)setOpen(false)})});
</script>
<script src="../static/js/i18n.js" defer></script>

<?php if ($isAuthenticated): ?>
<script src="../static/js/social-activity.js"></script>
<?php endif; ?>
