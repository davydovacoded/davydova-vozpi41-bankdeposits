<?php

declare(strict_types=1);
?>
        </main>
        <?php if (($currentSection ?? '') !== 'home'): ?>
            <footer class="site-footer"><span>© R-Bank, 2026</span></footer>
        <?php endif; ?>
    </div>
</div>
<div class="project-modal" id="project-modal" hidden>
    <div class="project-modal-backdrop" data-modal-close></div>
    <section class="project-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="project-modal-title" tabindex="-1">
        <button class="project-modal-close" type="button" aria-label="Закрыть окно" data-modal-close>×</button>
        <h2 id="project-modal-title">Информация о проекте</h2>
        <div class="project-modal-grid">
            <article><h3>Разработчик</h3><p>Давыдова Анастасия</p><small>ВОЗПИ41</small></article>
            <article><h3>Преподаватель</h3><p>Ступина Мария Валерьевна</p><small>Разработка Web-приложений</small></article>
            <article><h3>Технологии</h3><p>PHP (PDO), MySQL, HTML, CSS, JavaScript, InfinityFree</p></article>
            <article><h3>О проекте</h3><p>R-Bank — веб-приложение для управления банковскими вкладами. Сервис позволяет работать с данными клиентов, видами вкладов и банковскими счетами, а также формировать годовую ведомость доходов.</p></article>
        </div>
        <div class="project-labs">
            <details>
                <summary>Что было реализовано в лабораторной №3</summary>
                <p>Была разработана база данных для хранения информации о клиентах, видах банковских вкладов и открытых счетах. Реализованы функции добавления, просмотра, редактирования и удаления записей во всех основных разделах. Настроены связи между таблицами и обработка данных с использованием PHP и MySQL. Дополнительно создана годовая ведомость для расчета и отображения доходов клиентов по банковским вкладам.</p>
            </details>
            <details>
                <summary>Что было реализовано в лабораторной №4</summary>
                <p>В приложение добавлена система регистрации и авторизации пользователей с безопасным хранением паролей. Реализовано разграничение прав доступа для трех ролей: гостя, оператора и администратора. Создан административный раздел для просмотра, редактирования и одобрения заявок новых пользователей. Дополнительно реализованы учет количества входов, отображение предыдущего посещения, функция „Запомнить меня“ и страницы ограничения доступа.</p>
            </details>
        </div>
    </section>
</div>
</body>
</html>
