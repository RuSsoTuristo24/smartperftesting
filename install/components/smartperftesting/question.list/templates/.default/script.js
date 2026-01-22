BX.ready(function()
{
    const testIdElement = document.querySelector('[data-test-id]');
    const testId = testIdElement ? parseInt(testIdElement.dataset.testId || '0', 10) : 0;
    const questionsList = document.getElementById('questions-list');

    if (!questionsList)
    {
        return;
    }

    // Инициализация drag and drop для карточек вопросов
    initDragAndDrop();

    // Перемещение вопросов вверх/вниз
    questionsList.addEventListener('click', function(e)
    {
        const target = e.target;
        const card = target.closest('.ui-tile-box');
        const button = target.closest('button');

        if (!button || !card)
        {
            return;
        }

        if (button.classList.contains('move-up'))
        {
            const prev = card.previousElementSibling;
            if (prev)
            {
                questionsList.insertBefore(card, prev);
                updateNumbers();
                highlightMovedCard(card);
                updateSort();
            }
        }
        else if (button.classList.contains('move-down'))
        {
            const next = card.nextElementSibling;
            if (next)
            {
                questionsList.insertBefore(next, card);
                updateNumbers();
                highlightMovedCard(card);
                updateSort();
            }
        }
        else if (button.classList.contains('delete-question'))
        {
            const questionId = parseInt(button.dataset.id || '0', 10);
            const confirmMessage = BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_DELETE_CONFIRM']
                || 'Вы уверены, что хотите удалить этот вопрос?';
            const confirmTitle = BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_DELETE_CONFIRM_TITLE']
                || 'Подтверждение удаления';

            BX.UI.Dialogs.MessageBox.confirm(
                confirmMessage,
                confirmTitle,
                function()
                {
                    return deleteQuestion(questionId, card);
                }
            );
        }
        else if (button.classList.contains('toggle-required'))
        {
            const questionId = parseInt(button.dataset.id || '0', 10);
            toggleRequired(questionId, button, card);
        }
    });

    /**
     * Обновление номеров вопросов в счетчике слева (мгновенно).
     */
    function updateNumbers()
    {
        const cards = questionsList.querySelectorAll('.ui-tile-box');
        cards.forEach((card, index) =>
        {
            const counterValue = card.querySelector('.ui-system-label__value');
            if (counterValue)
            {
                counterValue.textContent = index + 1;
            }
        });
    }

    /**
     * Подсветка перемещенного вопроса на 500ms.
     *
     * @param {HTMLElement} card Элемент карточки вопроса
     */
    function highlightMovedCard(card)
    {
        // Удаляем класс подсветки, если он уже есть
        card.classList.remove('moved-highlight');

        // Принудительно перерисовываем, чтобы гарантировать удаление класса
        void card.offsetWidth;

        // Добавляем класс подсветки
        card.classList.add('moved-highlight');

        // Убираем подсветку через 500ms
        setTimeout(function()
        {
            card.classList.remove('moved-highlight');
        }, 500);
    }

    /**
     * Инициализация drag and drop для перетаскивания вопросов.
     */
    function initDragAndDrop()
    {
        const cards = questionsList.querySelectorAll('.ui-tile-box');
        let draggedElement = null;
        let scrollInterval = null;
        let mouseY = 0;
        let isDragging = false;

        // Создаем индикаторы скроллинга
        const scrollIndicatorTop = document.createElement('div');
        scrollIndicatorTop.className = 'drag-scroll-indicator top';
        document.body.appendChild(scrollIndicatorTop);

        const scrollIndicatorBottom = document.createElement('div');
        scrollIndicatorBottom.className = 'drag-scroll-indicator bottom';
        document.body.appendChild(scrollIndicatorBottom);

        // Отслеживание позиции мыши теперь через dragover события

        /**
         * Автоматический скроллинг при приближении к краям экрана.
         */
        function startAutoScroll()
        {
            if (scrollInterval)
            {
                return;
            }

            const scrollZone = 100; // Зона в пикселях от края экрана
            const scrollSpeed = 10; // Скорость скроллинга

            scrollInterval = setInterval(function()
            {
                if (!isDragging)
                {
                    stopAutoScroll();
                    return;
                }

                const viewportHeight = window.innerHeight;
                const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
                const scrollBottom = scrollTop + viewportHeight;
                const documentHeight = Math.max(
                    document.body.scrollHeight,
                    document.documentElement.scrollHeight
                );

                let shouldScrollUp = false;
                let shouldScrollDown = false;

                // Проверяем верхнюю зону
                if (mouseY < scrollZone && scrollTop > 0)
                {
                    shouldScrollUp = true;
                    window.scrollBy(0, -scrollSpeed);
                    scrollIndicatorTop.classList.add('show');
                }
                else
                {
                    scrollIndicatorTop.classList.remove('show');
                }

                // Проверяем нижнюю зону
                if (mouseY > viewportHeight - scrollZone && scrollBottom < documentHeight)
                {
                    shouldScrollDown = true;
                    window.scrollBy(0, scrollSpeed);
                    scrollIndicatorBottom.classList.add('show');
                }
                else
                {
                    scrollIndicatorBottom.classList.remove('show');
                }

                // Если не скроллим, скрываем индикаторы
                if (!shouldScrollUp && !shouldScrollDown)
                {
                    scrollIndicatorTop.classList.remove('show');
                    scrollIndicatorBottom.classList.remove('show');
                }
            }, 16); // ~60 FPS
        }

        /**
         * Остановка автоматического скроллинга.
         */
        function stopAutoScroll()
        {
            if (scrollInterval)
            {
                clearInterval(scrollInterval);
                scrollInterval = null;
            }
            scrollIndicatorTop.classList.remove('show');
            scrollIndicatorBottom.classList.remove('show');
        }

        // Поддержка колесика мыши во время drag
        function handleWheel(e)
        {
            if (isDragging)
            {
                e.preventDefault();
                window.scrollBy(0, e.deltaY);
            }
        }
        
        document.addEventListener('wheel', handleWheel, { passive: false });
        
        // Отслеживание позиции мыши через dragover на списке (для автоскролла)
        questionsList.addEventListener('dragover', function(e)
        {
            if (isDragging && e.clientY !== undefined)
            {
                mouseY = e.clientY;
            }
        });

        cards.forEach(function(card)
        {
            // Делаем карточку перетаскиваемой
            card.draggable = true;
            card.style.cursor = 'move';

            card.addEventListener('dragstart', function(e)
            {
                draggedElement = this;
                isDragging = true;
                this.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/html', this.innerHTML);

                // Инициализируем позицию мыши
                mouseY = e.clientY || 0;
                
                // Запускаем автоскролл
                startAutoScroll();
            });

            card.addEventListener('dragend', function(e)
            {
                this.classList.remove('dragging');
                questionsList.querySelectorAll('.ui-tile-box').forEach(function(item)
                {
                    item.classList.remove('drag-over');
                });
                draggedElement = null;
                isDragging = false;

                // Останавливаем автоскролл
                stopAutoScroll();
                
                // Очищаем позицию мыши
                mouseY = 0;
            });

            card.addEventListener('dragover', function(e)
            {
                if (e.preventDefault)
                {
                    e.preventDefault();
                }
                e.dataTransfer.dropEffect = 'move';

                if (draggedElement && draggedElement !== this)
                {
                    this.classList.add('drag-over');
                }

                return false;
            });

            card.addEventListener('dragleave', function(e)
            {
                this.classList.remove('drag-over');
            });

            card.addEventListener('drop', function(e)
            {
                if (e.stopPropagation)
                {
                    e.stopPropagation();
                }

                if (e.preventDefault)
                {
                    e.preventDefault();
                }

                this.classList.remove('drag-over');

                if (draggedElement && draggedElement !== this)
                {
                    // Определяем, куда вставлять элемент
                    const allCards = Array.from(questionsList.querySelectorAll('.ui-tile-box'));
                    const draggedIndex = allCards.indexOf(draggedElement);
                    const targetIndex = allCards.indexOf(this);

                    if (draggedIndex < targetIndex)
                    {
                        questionsList.insertBefore(draggedElement, this.nextSibling);
                    }
                    else
                    {
                        questionsList.insertBefore(draggedElement, this);
                    }

                    updateNumbers();
                    highlightMovedCard(draggedElement);
                    updateSort();
                }

                return false;
            });

            // Предотвращаем drag для кнопок, ссылок и превью
            const buttons = card.querySelectorAll('button, a, .question-preview-trigger');
            buttons.forEach(function(button)
            {
                button.addEventListener('mousedown', function(e)
                {
                    e.stopPropagation();
                });
                button.draggable = false;
            });
        });
    }

    /**
     * Простой парсер markdown для превью.
     */
    function parseMarkdown(text)
    {
        // Убираем HTML-сущности <br> которые были добавлены nl2br
        text = text.replace(/<br\s*\/?>/gi, '\n');

        // Экранируем HTML
        text = text
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');

        // Блоки кода ```language ... ``` - оборачиваем в спойлер
        text = text.replace(/```(\w*)\n?([\s\S]*?)```/g, function(match, lang, code)
        {
            code = code.trim();
            const langLabel = lang ? lang.toUpperCase() : 'CODE';
            return '\n<details class="code-spoiler"><summary>' + langLabel + '</summary><pre class="code-block' + (lang ? ' language-' + lang : '') + '"><code>' + code + '</code></pre></details>\n';
        });

        // Инлайн код `code`
        text = text.replace(/`([^`]+)`/g, '<code class="inline-code">$1</code>');

        // Жирный текст **text**
        text = text.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');

        // Курсив *text*
        text = text.replace(/\*([^*]+)\*/g, '<em>$1</em>');

        // Обрабатываем переносы строк (но не внутри pre)
        const parts = text.split(/(<pre[\s\S]*?<\/pre>)/g);
        text = parts.map(function(part)
        {
            if (part.startsWith('<pre'))
            {
                return part;
            }
            // Заменяем 2+ переносов на один параграф-разделитель
            part = part.replace(/\n{2,}/g, '</p><p>');
            // Одиночные переносы - просто пробел или мягкий перенос
            part = part.replace(/\n/g, ' ');
            return part;
        }).join('');

        // Оборачиваем в параграфы
        text = '<p>' + text + '</p>';
        // Убираем пустые параграфы
        text = text.replace(/<p>\s*<\/p>/g, '');
        // Убираем параграфы вокруг pre
        text = text.replace(/<p>\s*(<pre)/g, '$1');
        text = text.replace(/(<\/pre>)\s*<\/p>/g, '$1');

        return text;
    }

    /**
     * Инициализация превью вопросов с динамическим позиционированием.
     */
    function initQuestionPreviews()
    {
        const triggers = document.querySelectorAll('.question-preview-trigger');

        triggers.forEach(function(trigger)
        {
            const tooltip = trigger.querySelector('.question-preview-tooltip');
            const content = trigger.querySelector('.question-preview-content');
            if (!tooltip || !content)
            {
                return;
            }

            // Парсим markdown один раз при инициализации
            const originalText = content.innerHTML;
            content.innerHTML = parseMarkdown(originalText);

            trigger.addEventListener('mouseenter', function()
            {
                // Сбрасываем позиционирование
                tooltip.style.left = '50%';
                tooltip.style.right = 'auto';
                tooltip.style.bottom = 'calc(100% + 10px)';
                tooltip.style.top = 'auto';
                tooltip.style.transform = 'translateX(-50%)';
                tooltip.classList.remove('position-left', 'position-right', 'position-bottom');

                // Делаем видимым для измерения
                tooltip.style.visibility = 'hidden';
                tooltip.style.opacity = '0';
                tooltip.style.display = 'block';

                const rect = tooltip.getBoundingClientRect();
                const viewportWidth = window.innerWidth;
                const viewportHeight = window.innerHeight;

                // Проверяем выход за верхний край - показываем снизу
                if (rect.top < 10)
                {
                    tooltip.style.bottom = 'auto';
                    tooltip.style.top = 'calc(100% + 10px)';
                    tooltip.classList.add('position-bottom');
                }

                // Проверяем выход за левый/правый край
                if (rect.left < 10)
                {
                    tooltip.style.left = '0';
                    tooltip.style.transform = 'translateX(0)';
                    tooltip.classList.add('position-left');
                }
                else if (rect.right > viewportWidth - 10)
                {
                    tooltip.style.left = 'auto';
                    tooltip.style.right = '0';
                    tooltip.style.transform = 'translateX(0)';
                    tooltip.classList.add('position-right');
                }

                // Возвращаем нормальное отображение
                tooltip.style.visibility = '';
                tooltip.style.opacity = '';
                tooltip.style.display = '';
            });
        });
    }

    // Инициализируем превью
    initQuestionPreviews();

    /**
     * Обновление сортировки вопросов через AJAX.
     */
    function updateSort()
    {
        const cards = questionsList.querySelectorAll('.ui-tile-box');
        const questionIds = Array.from(cards).map(card => parseInt(card.dataset.questionId || '0', 10));

        BX.ajax.runComponentAction('smartperftesting:question.list', 'updateSort', {
            mode: 'class',
            data: {
                testId: testId,
                questionIds: questionIds
            }
        }).then(function(response)
        {
            if (response.status === 'success')
            {
                const successMessage = BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_SORT_UPDATED']
                    || 'Порядок вопросов сохранен';

                BX.UI.Notification.Center.notify({
                    content: successMessage
                });
            }
        }, function(response)
        {
            const errorMessage = response.errors && response.errors[0]
                ? response.errors[0].message
                : (BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_SORT_UPDATE_ERROR'] || 'Ошибка обновления сортировки');

            BX.UI.Notification.Center.notify({
                content: errorMessage
            });

            // В случае ошибки пересчитываем номера, чтобы откатить изменения
            updateNumbers();
        });
    }

    /**
     * Удаление вопроса через AJAX.
     *
     * @param {number} questionId ID вопроса
     * @param {HTMLElement} card Элемент карточки вопроса
     * @returns {Promise} Promise, который разрешается при успешном удалении или отклоняется при ошибке
     */
    function deleteQuestion(questionId, card)
    {
        return BX.ajax.runComponentAction('smartperftesting:question.list', 'deleteQuestion', {
            mode: 'class',
            data: { questionId: questionId }
        }).then(function(response)
        {
            if (response.status === 'success')
            {
                card.remove();

                const successMessage = BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_QUESTION_DELETED']
                    || 'Вопрос удален';

                BX.UI.Notification.Center.notify({
                    content: successMessage
                });

                // Проверяем, остались ли вопросы
                if (questionsList.children.length === 0)
                {
                    location.reload();
                }

                return response;
            }
            else
            {
                const errorMessage = response.errors && response.errors[0]
                    ? response.errors[0].message
                    : (BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_DELETE_ERROR'] || 'Ошибка удаления вопроса');

                BX.UI.Notification.Center.notify({
                    content: errorMessage
                });

                throw new Error(errorMessage);
            }
        }, function(response)
        {
            const errorMessage = response.errors && response.errors[0]
                ? response.errors[0].message
                : (BX.message['SMART_PERF_TESTING_TESTING_EDIT_JS_DELETE_ERROR'] || 'Ошибка удаления вопроса');

            BX.UI.Notification.Center.notify({
                content: errorMessage
            });

            throw new Error(errorMessage);
        });
    }

    /**
     * Переключение статуса "Обязательный" вопроса через AJAX.
     *
     * @param {number} questionId ID вопроса
     * @param {HTMLElement} button Элемент кнопки
     * @param {HTMLElement} card Элемент карточки вопроса
     */
    function toggleRequired(questionId, button, card)
    {
        const currentRequired = button.dataset.required === 'Y';
        const newRequired = !currentRequired;

        BX.ajax.runComponentAction('smartperftesting:question.list', 'toggleRequired', {
            mode: 'class',
            data: {
                questionId: questionId,
                isRequired: newRequired ? 'Y' : 'N'
            }
        }).then(function(response)
        {
            if (response.status === 'success')
            {
                // Обновляем состояние кнопки
                button.dataset.required = newRequired ? 'Y' : 'N';

                if (newRequired)
                {
                    button.classList.remove('--style-outline');
                    button.classList.add('--style-success');
                }
                else
                {
                    button.classList.remove('--style-success');
                    button.classList.add('--style-outline');
                }

                const successMessage = newRequired
                    ? (BX.message['SMART_PERF_TESTING_QUESTION_MARKED_REQUIRED'] || 'Вопрос отмечен как обязательный')
                    : (BX.message['SMART_PERF_TESTING_QUESTION_UNMARKED_REQUIRED'] || 'Вопрос больше не обязательный');

                BX.UI.Notification.Center.notify({
                    content: successMessage
                });
            }
        }, function(response)
        {
            const errorMessage = response.errors && response.errors[0]
                ? response.errors[0].message
                : (BX.message['SMART_PERF_TESTING_QUESTION_TOGGLE_ERROR'] || 'Ошибка изменения статуса вопроса');

            BX.UI.Notification.Center.notify({
                content: errorMessage
            });
        });
    }
});

