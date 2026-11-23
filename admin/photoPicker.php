<?php
function photoPickerTrigger(?string $id, string $label, string $hint): void
{
    $tag = $id === null ? 'summary' : 'button';
    ?>
    <<?= $tag ?> class="photo-picker__trigger" <?php if ($id !== null): ?>type="button" id="<?= htmlspecialchars($id, ENT_QUOTES, 'UTF-8') ?>"<?php endif; ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 5H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7M3 17l5-5 4 4 3-3 6 6m-3-16v7m-3-3h6"/><circle cx="8" cy="9" r="1"/></svg>
        <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        <small><?= htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') ?></small>
    </<?= $tag ?>>
    <?php
}
