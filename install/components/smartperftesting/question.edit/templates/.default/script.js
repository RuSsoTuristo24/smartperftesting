BX.ready(function()
{
    const form = document.getElementById('question-form');
    const questionTextElement = document.getElementById('question-text');
    const typeSelect = document.getElementById('question-type');
    const optionsList = document.getElementById('options-list');
    const addOptionBtn = document.getElementById('add-option');
    const referenceAnswerTextarea = document.getElementById('reference-answer');
    const validationRulesTextarea = document.getElementById('validation-rules');

    if (!form || !questionTextElement)
    {
        return;
    }

    // Получаем начальный индекс для вариантов ответов из data-атрибута
    const optionsContainer = document.getElementById('options-container');
    let optionIndex = optionsContainer && optionsContainer.dataset.optionIndex
        ? parseInt(optionsContainer.dataset.optionIndex, 10)
        : 1;

    // Инициализируем EasyMDE для поля "Текст вопроса"
    const easyMDE = new EasyMDE({
        element: questionTextElement,
        spellChecker: false,
        autosave: {
            enabled: false
        },
        toolbar: [
            'bold', 'italic', 'heading', '|',
            'code', 'quote', '|',
            'unordered-list', 'ordered-list', '|',
            'preview', 'side-by-side', 'fullscreen', '|',
            'guide'
        ],
        placeholder: BX.message['SMART_PERF_TESTING_QUESTION_EDIT_JS_PLACEHOLDER']
            || 'Введите текст вопроса с поддержкой Markdown...',
        renderingConfig: {
            codeSyntaxHighlighting: true
        },
        minHeight: '60px',
        maxHeight: 'none',
        resizable: true
    });

    // Автоматическое растяжение для EasyMDE после инициализации
    if (easyMDE && easyMDE.codemirror)
    {
        const codemirror = easyMDE.codemirror;
        const editorElement = codemirror.getWrapperElement();
        const scrollElement = codemirror.getScrollerElement();

        if (scrollElement)
        {
            scrollElement.style.paddingBottom = '30px';
        }

        function updateEditorHeight()
        {
            codemirror.setSize(null, 'auto');
            const scrollHeight = codemirror.getScrollInfo().height;
            const minHeight = 60;
            const newHeight = Math.max(scrollHeight + 40, minHeight);
            editorElement.style.height = newHeight + 'px';
            codemirror.refresh();
        }

        codemirror.on('change', updateEditorHeight);
        codemirror.on('cursorActivity', function()
        {
            setTimeout(updateEditorHeight, 50);
        });

        setTimeout(updateEditorHeight, 100);
    }

    // Автоматическое растяжение textarea
    function autoExpandTextarea(textarea)
    {
        if (!textarea)
        {
            return;
        }

        textarea.style.height = 'auto';
        const scrollHeight = textarea.scrollHeight;
        const minHeight = 60;
        const newHeight = Math.max(scrollHeight, minHeight);
        textarea.style.height = newHeight + 'px';
    }

    // Функция переключения между типами вопросов
    function updateQuestionType()
    {
        const optionsContainerEl = document.getElementById('options-container');
        const referenceContainerEl = document.getElementById('reference-answer-container');
        const validationRulesContainerEl = document.getElementById('validation-rules-container');

        if (typeSelect.value === 'SINGLE' || typeSelect.value === 'MULTI')
        {
            if (optionsContainerEl)
            {
                optionsContainerEl.style.display = 'block';
            }
            if (referenceContainerEl)
            {
                referenceContainerEl.style.display = 'none';
            }
            if (validationRulesContainerEl)
            {
                validationRulesContainerEl.style.display = 'none';
            }

            if (optionsList)
            {
                optionsList.querySelectorAll('textarea').forEach(function(textarea)
                {
                    textarea.required = true;
                    autoExpandTextarea(textarea);
                });
            }
        }
        else
        {
            if (optionsContainerEl)
            {
                optionsContainerEl.style.display = 'none';
            }
            if (referenceContainerEl)
            {
                referenceContainerEl.style.display = 'block';
            }
            if (validationRulesContainerEl)
            {
                validationRulesContainerEl.style.display = 'block';
            }

            if (optionsList)
            {
                optionsList.querySelectorAll('textarea').forEach(function(textarea)
                {
                    textarea.required = false;
                });
            }

            if (referenceAnswerTextarea)
            {
                autoExpandTextarea(referenceAnswerTextarea);
            }

            if (validationRulesTextarea)
            {
                autoExpandTextarea(validationRulesTextarea);
            }
        }
    }

    // Вызываем при загрузке страницы
    updateQuestionType();

    // Переключение между типами вопросов
    if (typeSelect)
    {
        typeSelect.addEventListener('change', updateQuestionType);
    }

    // Добавление варианта ответа
    if (addOptionBtn && optionsList)
    {
        addOptionBtn.addEventListener('click', function()
        {
            const row = document.createElement('div');
            row.className = 'ui-ctl-row option-row mb-2';
            row.innerHTML =
                '<div class="ui-ctl ui-ctl-textarea ui-ctl-md ui-ctl-block">' +
                '<textarea class="ui-ctl-element" name="options[' + optionIndex + '][TEXT]" placeholder="' +
                (BX.message['SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_TEXT'] || 'Текст варианта') +
                '" required></textarea>' +
                '</div>' +
                '<div class="option-controls-group">' +
                '<div class="ui-ctl ui-ctl-checkbox ui-ctl-w50">' +
                '<label class="ui-ctl-label-ext">' +
                '<input type="checkbox" class="ui-ctl-element" name="options[' + optionIndex + '][IS_CORRECT]" value="Y">' +
                '<div class="ui-ctl-label-text">' +
                (BX.message['SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_CORRECT'] || 'Верный') +
                '</div>' +
                '</label>' +
                '</div>' +
                '<div class="option-delete-button-wrap">' +
                '<button type="button" class="ui-btn ui-btn-xs ui-btn-danger remove-option">' +
                (BX.message['SMART_PERF_TESTING_QUESTION_EDIT_FIELD_OPTION_DELETE'] || 'Удалить ответ') +
                '</button>' +
                '</div>' +
                '</div>';

            optionsList.appendChild(row);

            const newTextarea = row.querySelector('textarea');
            if (newTextarea)
            {
                autoExpandTextarea(newTextarea);
                newTextarea.addEventListener('input', function()
                {
                    autoExpandTextarea(this);
                });
            }

            optionIndex++;
        });
    }

    // Удаление варианта ответа
    if (optionsList)
    {
        optionsList.addEventListener('click', function(e)
        {
            if (e.target.classList.contains('remove-option'))
            {
                const row = e.target.closest('.option-row');
                if (optionsList.children.length > 1)
                {
                    row.remove();
                }
                else
                {
                    BX.UI.Notification.Center.notify({
                        content: BX.message['SMART_PERF_TESTING_QUESTION_EDIT_JS_OPTION_MIN_REQUIRED']
                            || 'Должен остаться хотя бы один вариант'
                    });
                }
            }
        });

        optionsList.addEventListener('input', function(e)
        {
            if (e.target.tagName === 'TEXTAREA' && e.target.closest('.option-row'))
            {
                autoExpandTextarea(e.target);
            }
        });
    }

    // При загрузке страницы растягиваем все существующие textarea
    setTimeout(function()
    {
        if (optionsList)
        {
            optionsList.querySelectorAll('textarea').forEach(function(textarea)
            {
                autoExpandTextarea(textarea);
            });
        }

        if (referenceAnswerTextarea)
        {
            autoExpandTextarea(referenceAnswerTextarea);
        }

        if (validationRulesTextarea)
        {
            autoExpandTextarea(validationRulesTextarea);
        }
    }, 100);

    // Добавляем прослушиватель событий для эталонного ответа
    if (referenceAnswerTextarea)
    {
        referenceAnswerTextarea.style.height = '';

        referenceAnswerTextarea.addEventListener('input', function()
        {
            autoExpandTextarea(this);
        });

        referenceAnswerTextarea.addEventListener('paste', function()
        {
            setTimeout(function()
            {
                autoExpandTextarea(this);
            }.bind(this), 10);
        });
    }

    // Добавляем прослушиватель событий для критериев проверки
    if (validationRulesTextarea)
    {
        validationRulesTextarea.style.height = '';

        validationRulesTextarea.addEventListener('input', function()
        {
            autoExpandTextarea(this);
        });

        validationRulesTextarea.addEventListener('paste', function()
        {
            setTimeout(function()
            {
                autoExpandTextarea(this);
            }.bind(this), 10);
        });
    }

    // Отправка формы
    form.addEventListener('submit', function(e)
    {
        e.preventDefault();

        const questionText = easyMDE.value().trim();
        questionTextElement.value = questionText;

        if (!questionText)
        {
            BX.UI.Notification.Center.notify({
                content: BX.message['SMART_PERF_TESTING_QUESTION_EDIT_JS_TEXT_REQUIRED']
                    || 'Пожалуйста, введите текст вопроса.'
            });

            return;
        }

        const formData = new FormData(form);
        const questionData = {
            ID: formData.get('ID'),
            TEST_ID: formData.get('TEST_ID'),
            TEXT: formData.get('TEXT'),
            TYPE: formData.get('TYPE'),
            REFERENCE_ANSWER: formData.get('REFERENCE_ANSWER'),
            VALIDATION_RULES: formData.get('VALIDATION_RULES'),
            POINTS: formData.get('POINTS'),
            SORT: formData.get('SORT'),
            IS_REQUIRED: formData.get('IS_REQUIRED') === 'Y' ? 'Y' : 'N',
        };

        const options = [];
        if (optionsList)
        {
            const optionRows = optionsList.querySelectorAll('.option-row');
            optionRows.forEach(function(row)
            {
                const textarea = row.querySelector('textarea');
                const checkbox = row.querySelector('input[type="checkbox"]');
                if (textarea && checkbox)
                {
                    const text = textarea.value;
                    const isCorrect = checkbox.checked ? 'Y' : 'N';
                    if (text.trim())
                    {
                        options.push({ TEXT: text, IS_CORRECT: isCorrect });
                    }
                }
            });
        }

        BX.ajax.runComponentAction('smartperftesting:question.edit', 'save', {
            mode: 'class',
            data: {
                questionData: questionData,
                options: options
            }
        }).then(function(response)
        {
            if (response.status === 'success')
            {
                BX.UI.Notification.Center.notify({
                    content: BX.message['SMART_PERF_TESTING_QUESTION_EDIT_JS_SAVED']
                        || 'Вопрос сохранен!'
                });

                setTimeout(function()
                {
                    window.location.href = '/smartperftesting/edit/?test_id=' + response.data.test_id;
                }, 500);
            }
        }, function(response)
        {
            if (response)
            {
                console.error('Error saving question:', response);
            }
            const errorMsg = response.errors && response.errors[0]
                ? response.errors[0].message
                : (BX.message['SMART_PERF_TESTING_QUESTION_EDIT_JS_SAVE_ERROR_DEFAULT'] || 'Ошибка сохранения вопроса');

            BX.UI.Notification.Center.notify({ content: errorMsg });
        });
    });
});

