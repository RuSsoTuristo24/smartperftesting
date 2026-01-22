BX.ready(function()
{
    if (typeof window.ReportsExport === 'undefined')
    {
        window.ReportsExport = {
            popup: null,

            /**
             * Обработка markdown-блоков кода в тексте
             * @param {string} text - текст с markdown
             * @returns {string} - HTML с обработанными блоками кода
             */
            processMarkdown: function(text)
            {
                if (!text) return '';
                
                // Экранируем HTML
                text = BX.util.htmlspecialchars(text);
                
                // Обрабатываем блоки кода с тройными кавычками ```
                text = text.replace(/```([a-z]*)\n([\s\S]*?)```/g, function(match, lang, code)
                {
                    return '<pre style="background-color: #f5f5f5; padding: 10px; border-radius: 5px; overflow-x: auto; margin: 10px 0;"><code>' + code + '</code></pre>';
                });
                
                // Обрабатываем inline-код с одинарными кавычками `code`
                text = text.replace(/`([^`]+)`/g, function(match, code)
                {
                    return '<code style="background-color: #f5f5f5; padding: 2px 5px; border-radius: 3px;">' + code + '</code>';
                });
                
                // Обрабатываем жирный текст **text** или __text__
                text = text.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
                text = text.replace(/__(.+?)__/g, '<strong>$1</strong>');
                
                // Обрабатываем курсив *text* или _text_
                text = text.replace(/\*(.+?)\*/g, '<em>$1</em>');
                text = text.replace(/_(.+?)_/g, '<em>$1</em>');
                
                // Сохраняем переносы строк (но не внутри pre/code)
                text = text.replace(/\n/g, '<br>');
                
                return text;
            },

            exportToExcel: function()
            {
                const filter = {
                    test_id: document.getElementById('test_id').value,
                    status: document.getElementById('status').value,
                    external_user_id: document.getElementById('external_user_id').value,
                    external_user_last_name: document.getElementById('external_user_last_name').value,
                    external_user_name: document.getElementById('external_user_name').value,
                    external_user_email: document.getElementById('external_user_email').value,
                    date_from: document.getElementById('date_from').value,
                    date_to: document.getElementById('date_to').value,
                };
                
                BX.ajax.runComponentAction('smartperftesting:testing.reports', 'exportExcel', {
                    mode: 'class',
                    data: { filter: filter }
                }).then(function(response)
                {
                    if (response.status === 'success' && response.data)
                    {
                        const byteCharacters = atob(response.data.content);
                        const byteNumbers = new Array(byteCharacters.length);
                        for (let i = 0; i < byteCharacters.length; i++)
                        {
                            byteNumbers[i] = byteCharacters.charCodeAt(i);
                        }
                        const byteArray = new Uint8Array(byteNumbers);
                        const blob = new Blob([byteArray], { type: 'text/csv;charset=windows-1251' });
                        
                        const url = window.URL.createObjectURL(blob);
                        const a = document.createElement('a');
                        a.href = url;
                        a.download = response.data.filename;
                        document.body.appendChild(a);
                        a.click();
                        document.body.removeChild(a);
                        window.URL.revokeObjectURL(url);
                        
                        BX.UI.Notification.Center.notify({
                            content: BX.message['SMART_PERF_TESTING_REPORTS_JS_EXPORT_SUCCESS'] || 'Файл успешно экспортирован'
                        });
                    }
                    else
                    {
                        if (response)
                        {
                            console.error('Export error:', response);
                        }
                        BX.UI.Notification.Center.notify({
                            content: BX.message['SMART_PERF_TESTING_REPORTS_JS_EXPORT_ERROR'] || 'Ошибка экспорта'
                        });
                    }
                }, function(response)
                {
                    if (response)
                    {
                        console.error('Export network error:', response);
                    }
                    BX.UI.Notification.Center.notify({
                        content: BX.message['SMART_PERF_TESTING_REPORTS_JS_EXPORT_ERROR'] || 'Ошибка экспорта'
                    });
                });
            },

            viewDetails: function(attemptId)
            {
                if (this.popup)
                {
                    this.popup.destroy();
                }

                const titleText = (BX.message['SMART_PERF_TESTING_REPORTS_JS_DETAILS_TITLE'] || 'Детальный просмотр результатов попытки #') + attemptId;

                this.popup = new BX.PopupWindow('report_details_popup_' + attemptId, null, {
                    autoHide: true,
                    closeByEsc: true,
                    closeIcon: { opacity: 1 },
                    width: 1200,
                    lightShadow: true,
                    contentColor: 'white',
                    zIndex: 100,
                    titleBar: titleText,
                    overlay: { opacity: 50 },
                    events: {
                        onPopupShow: function()
                        {
                            const loadingText = BX.message['SMART_PERF_TESTING_REPORTS_JS_LOADING'] || 'Загрузка...';
                            const loadingDetailsText = BX.message['SMART_PERF_TESTING_REPORTS_JS_LOADING_DETAILS'] || 'Загрузка деталей...';
                            
                            document.getElementById('popup-content-area').innerHTML = `
                                <div class="text-center py-5">
                                    <div class="spinner-border" role="status">
                                        <span class="sr-only">${loadingText}</span>
                                    </div>
                                    <p class="mt-2">${loadingDetailsText}</p>
                                </div>
                            `;
                            ReportsExport.loadDetails(attemptId);
                        },
                        onPopupClose: function()
                        {
                            ReportsExport.popup.destroy();
                            ReportsExport.popup = null;
                        }
                    },
                    content: '<div id="popup-content-area" style="padding: 20px;"></div>',
                });
                this.popup.show();
            },

            loadDetails: function(attemptId)
            {
                BX.ajax.runComponentAction('smartperftesting:testing.reports', 'getAttemptDetails', {
                    mode: 'class',
                    data: { attemptId: attemptId }
                }).then(function(response)
                {
                    if (response.status === 'success' && response.data)
                    {
                        ReportsExport.renderDetails(response.data.details);
                    }
                    else
                    {
                        const errorMsg = response.errors && response.errors[0] 
                            ? response.errors[0].message 
                            : (BX.message['SMART_PERF_TESTING_REPORTS_JS_LOAD_ERROR'] || 'Ошибка загрузки деталей');
                        document.getElementById('popup-content-area').innerHTML = `<div class="alert alert-danger">${errorMsg}</div>`;
                        BX.UI.Notification.Center.notify({ content: errorMsg });
                    }
                }, function(response)
                {
                    const errorMsg = response.errors && response.errors[0] 
                        ? response.errors[0].message 
                        : (BX.message['SMART_PERF_TESTING_REPORTS_JS_NETWORK_ERROR'] || 'Ошибка сети при загрузке деталей');
                    document.getElementById('popup-content-area').innerHTML = `<div class="alert alert-danger">${errorMsg}</div>`;
                    BX.UI.Notification.Center.notify({ content: errorMsg });
                });
            },

            renderDetails: function(details)
            {
                let html = '';
                if (details && details.length > 0)
                {
                    const detailsTitle = BX.message['SMART_PERF_TESTING_REPORTS_JS_DETAILS_TITLE_TEXT'] || 'Детальный разбор ответов:';
                    html += `<h5 class="mb-3">${detailsTitle}</h5>`;
                    
                    details.forEach(function(detail, index)
                    {
                        const isCorrect = detail.is_correct;
                        const borderColor = isCorrect ? '#28a745' : '#dc3545';
                        const bgColor = isCorrect ? '#d4edda' : '#f8d7da';
                        const textColor = isCorrect ? '#155724' : '#721c24';
                        const statusText = isCorrect 
                            ? (BX.message['SMART_PERF_TESTING_REPORTS_JS_CORRECT'] || 'ВЕРНО')
                            : (BX.message['SMART_PERF_TESTING_REPORTS_JS_INCORRECT'] || 'НЕВЕРНО');
                        const icon = isCorrect ? '✅' : '❌';
                        const questionText = BX.message['SMART_PERF_TESTING_REPORTS_JS_QUESTION'] || 'Вопрос';
                        const yourAnswerText = BX.message['SMART_PERF_TESTING_REPORTS_JS_YOUR_ANSWER'] || 'Ваш ответ';
                        const aiCommentText = BX.message['SMART_PERF_TESTING_REPORTS_JS_AI_COMMENT'] || 'Комментарий AI';
                        const commentText = BX.message['SMART_PERF_TESTING_REPORTS_JS_COMMENT'] || '💬 Комментарий:';
                        const notSpecifiedText = BX.message['SMART_PERF_TESTING_REPORTS_JS_NOT_SPECIFIED'] || 'Не указан';
                        const adminDebugCommentText = BX.message['SMART_TEST_ADMIN_DEBUG_COMMENT'] || '⚙️ Отладочный комментарий администратора';

                        html += `
                            <div class="card mb-3" style="border: 5px solid ${borderColor}; background-color: ${bgColor};">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <h6 class="mb-0" style="flex: 1; font-size: 16px; color: #333;">
                                            ${icon} <strong>${questionText} ${index + 1}:</strong> ${BX.util.htmlspecialchars(detail.question_text)}
                                        </h6>
                                        <span style="background-color: ${borderColor}; color: white; padding: 10px 20px; border-radius: 5px; font-weight: bold; font-size: 15px; white-space: nowrap; margin-left: 15px;">
                                            ${statusText}
                                        </span>
                                    </div>
                        `;

                        if (detail.question_type === 'FREE')
                        {
                            if (detail.user_answer_text)
                            {
                                const userAnswerHtml = BX.util.htmlspecialchars(detail.user_answer_text).replace(/\n/g, '<br>');
                                html += `<details class="mb-2">
<summary class="h6 cursor-pointer" style="color: #333;">${yourAnswerText}</summary>
<div class="alert alert-light mb-0" style="font-size: 14px; border-left: 5px solid #007bff; background-color: #f8f9fa; color: #212529; margin-top: 5px; text-align: left; white-space: pre-wrap;">${userAnswerHtml}</div>
</details>`;
                            }
                            if (detail.ai_comment)
                            {
                                const aiCommentHtml = ReportsExport.processMarkdown(detail.ai_comment);
                                html += `<details class="mb-2">
<summary class="h6 cursor-pointer" style="color: #333;">${aiCommentText}</summary>
<div class="alert alert-info mb-0" style="font-size: 14px; border-left: 5px solid #17a2b8; background-color: #d1ecf1; color: #0c5460; margin-top: 5px; text-align: left;">${aiCommentHtml}</div>
</details>`;
                            }
                            if (detail.admin_ai_comment)
                            {
                                const adminCommentHtml = ReportsExport.processMarkdown(detail.admin_ai_comment);
                                html += `<details class="mb-2">
<summary class="h6 cursor-pointer" style="color: #333;">${adminDebugCommentText}</summary>
<div class="alert alert-secondary mb-0" style="font-size: 14px; border-left: 5px solid #6f42c1; background-color: #e6e6fa; color: #383d41; margin-top: 5px; text-align: left; display: block;">${adminCommentHtml}</div>
</details>`;
                            }
                        }
                        else if (detail.question_type === 'SINGLE')
                        {
                            if (detail.user_answer_text)
                            {
                                const userAnswerHtml = BX.util.htmlspecialchars(detail.user_answer_text || notSpecifiedText).replace(/\n/g, '<br>');
                                html += `<div class="alert alert-light mb-2" style="font-size: 14px; border-left: 5px solid #007bff; background-color: #f8f9fa; color: #212529; text-align: left;"><strong>${yourAnswerText}:</strong> ${userAnswerHtml}</div>`;
                            }
                            if (detail.ai_comment)
                            {
                                const aiCommentHtml = ReportsExport.processMarkdown(detail.ai_comment);
                                html += `<div class="alert alert-info mb-0" style="font-size: 14px; border-left: 5px solid #17a2b8; background-color: #d1ecf1; color: #0c5460; text-align: left;"><strong>${commentText}</strong> ${aiCommentHtml}</div>`;
                            }
                        }
                        else if (detail.question_type === 'MULTI')
                        {
                            if (detail.user_answer_text)
                            {
                                const userAnswerHtml = BX.util.htmlspecialchars(detail.user_answer_text || notSpecifiedText).replace(/\n/g, '<br>');
                                html += `<details class="mb-2">
<summary class="h6 cursor-pointer" style="color: #333;">${yourAnswerText}</summary>
<div class="alert alert-light mb-0" style="font-size: 14px; border-left: 5px solid #007bff; background-color: #f8f9fa; color: #212529; margin-top: 5px; text-align: left; white-space: pre-wrap;">${userAnswerHtml}</div>
</details>`;
                            }
                            if (detail.ai_comment)
                            {
                                const aiCommentHtml = ReportsExport.processMarkdown(detail.ai_comment);
                                html += `<details class="mb-2">
<summary class="h6 cursor-pointer" style="color: #333;">${aiCommentText}</summary>
<div class="alert alert-info mb-0" style="font-size: 14px; border-left: 5px solid #17a2b8; background-color: #d1ecf1; color: #0c5460; margin-top: 5px; text-align: left;">${aiCommentHtml}</div>
</details>`;
                            }
                        }
                        
                        html += `
                                </div>
                            </div>
                        `;
                    });
                }
                else
                {
                    const noDetailsText = BX.message['SMART_PERF_TESTING_REPORTS_JS_NO_DETAILS'] || 'Детальные результаты не найдены.';
                    html = `<div class="alert alert-info">${noDetailsText}</div>`;
                }
                document.getElementById('popup-content-area').innerHTML = html;
            },

            toggleSelectAll: function(checked)
            {
                document.querySelectorAll('.attempt-checkbox').forEach(checkbox => {
                    checkbox.checked = checked;
                });
            },

            deleteSelected: function()
            {
                const checkboxes = document.querySelectorAll('.attempt-checkbox:checked');
                const attemptIds = Array.from(checkboxes).map(cb => parseInt(cb.value));

                if (attemptIds.length === 0)
                {
                    const noSelectionMsg = BX.message('SMART_PERF_TESTING_REPORTS_NO_SELECTION') 
                        || 'Выберите хотя бы одну попытку для удаления';
                    BX.UI.Notification.Center.notify({
                        content: noSelectionMsg,
                        position: 'top-right'
                    });
                    return;
                }

                const confirmMsg = BX.message('SMART_PERF_TESTING_REPORTS_DELETE_CONFIRM')
                    || 'Вы уверены, что хотите удалить выбранные попытки? Это действие необратимо!';

                if (!confirm(confirmMsg))
                {
                    return;
                }

                BX.ajax.runComponentAction('smartperftesting:testing.reports', 'deleteAttempts', {
                    mode: 'class',
                    data: {
                        attemptIds: attemptIds
                    }
                }).then(function(response) {
                    if (response.status === 'success')
                    {
                        const successMsg = BX.message('SMART_PERF_TESTING_REPORTS_DELETE_SUCCESS')
                            || 'Попытки успешно удалены';
                        
                        BX.UI.Notification.Center.notify({
                            content: successMsg,
                            position: 'top-right'
                        });

                        // Перезагружаем страницу для обновления таблицы
                        setTimeout(function() {
                            window.location.reload();
                        }, 1000);
                    }
                }, function(response) {
                    if (response)
                    {
                        console.error('Delete attempts error:', response);
                    }
                    const errorMsg = response.errors && response.errors[0]
                        ? response.errors[0].message
                        : (BX.message('SMART_PERF_TESTING_REPORTS_DELETE_ERROR') || 'Ошибка при удалении попыток');

                    BX.UI.Notification.Center.notify({
                        content: errorMsg,
                        position: 'top-right'
                    });
                });
            }
        };
    }
});

