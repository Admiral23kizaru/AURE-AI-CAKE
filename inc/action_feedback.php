<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

function action_flash(string $message, string $type = 'success'): void
{
    $_SESSION['cake_action_feedback'] = [$message, $type];
}

function action_feedback(string $message, string $type = 'success'): void
{
    $type = in_array($type, ['success', 'danger', 'warning', 'info'], true) ? $type : 'info';
    ?>
    <div class="alert alert-<?= e($type) ?>" data-action-feedback role="<?= $type === 'danger' ? 'alert' : 'status' ?>"><?= e($message) ?></div>
    <?php
}

function render_action_flash(): void
{
    $feedback = $_SESSION['cake_action_feedback'] ?? null;
    unset($_SESSION['cake_action_feedback']);
    if ($feedback !== null) {
        echo '<div class="container pt-3">';
        action_feedback($feedback[0], $feedback[1]);
        echo '</div>';
    }
}

function action_feedback_scripts(): void
{
    ?>
    <script defer src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.25/dist/sweetalert2.all.min.js" integrity="sha256-Tobw4i5HcbW4qsJMYTxmGAameLGvooTQPPatA9PiGgo=" crossorigin="anonymous"></script>
    <script defer src="<?= e(app_url('assets/js/action-feedback.js?v=1')) ?>"></script>
    <?php
}
