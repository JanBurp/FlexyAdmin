<p><a href="_admin/plugin/mailbox" class="btn btn-outline-primary">Terug naar overzicht</a></p>

<div class="card">
  <div class="card-header"><?=html_escape($email['date'])?> - <?=html_escape($email['reply-to'])?> - <?=html_escape($email['subject'])?></div>
  <div class="card-body">
    <?php // Security: show the (HTML) email in a sandboxed iframe, so scripts in an email can't run in the admin ?>
    <iframe sandbox="" srcdoc="<?=html_escape($email['body'])?>" style="width:100%;min-height:400px;border:0;"></iframe>
  </div>
</div>
