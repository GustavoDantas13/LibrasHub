<?php
// PHP can receive application settings through the process or the web server.
$handTalkToken = trim((string) (getenv('HAND_TALK_TOKEN') ?: ($_SERVER['HAND_TALK_TOKEN'] ?? $_ENV['HAND_TALK_TOKEN'] ?? '')));
if ($handTalkToken !== ''):
    $handTalkScript = defined('LIBRASHUB_LANDING') ? 'static/js/hand-talk.js?v=3' : '../static/js/hand-talk.js?v=3';
?>
<script defer src="<?= $handTalkScript ?>" data-hand-talk-token="<?= htmlspecialchars($handTalkToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"></script>
<?php endif; ?>
