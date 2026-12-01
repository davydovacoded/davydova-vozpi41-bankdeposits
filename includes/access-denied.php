<?php declare(strict_types=1); ?>
<section class="access-card" aria-labelledby="access-title">
    <span class="access-symbol" aria-hidden="true">!</span>
    <?php if (current_role() === 'guest'): ?>
        <h1 id="access-title">Упс! У вас нет доступа к этому разделу</h1>
        <p>Для продолжения необходимо авторизоваться.</p>
    <?php else: ?>
        <h1 id="access-title">Недостаточно прав для доступа к данному разделу</h1>
    <?php endif; ?>
    <div class="access-actions">
        <a class="button button-primary" href="/">На главную</a>
        <?php if (current_role() === 'guest'): ?>
            <a class="button button-secondary" href="/auth/login.php">Авторизоваться</a>
        <?php endif; ?>
    </div>
</section>
