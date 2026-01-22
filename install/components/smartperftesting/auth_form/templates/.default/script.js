/**
 * JavaScript для компонента формы авторизации smartperftesting:auth_form
 */

(function()
{
    'use strict';

    /**
     * Показывает уведомление через Bitrix UI Notification
     *
     * @param {string} message - Текст уведомления
     * @param {string} type - Тип уведомления ('success', 'error', 'alert')
     */
    function showNotification(message, type = 'success')
    {
        BX.UI.Notification.Center.notify({
            content: message,
            position: 'top-right',
            autoHideDelay: 3000,
            closeButton: true,
            category: `smartperftesting-${type}`,
        });
    }

    /**
     * Обрабатывает ошибки AJAX-ответа
     *
     * @param {Object} response - Ответ от сервера
     * @param {Object} messages - Объект с сообщениями локализации
     */
    function handleAjaxErrors(response, messages)
    {
        let errors = response.errors;
        if (!errors && response.data && response.data.errors)
        {
            errors = response.data.errors;
        }
        if (errors && Array.isArray(errors))
        {
            errors.forEach(error => showNotification(error.message, 'error'));
        }
        else
        {
            showNotification(messages.SMART_PERF_TESTING_GENERAL_ERROR_CLIENT_SIDE, 'error');
        }
    }

    /**
     * Обрабатывает отправку формы идентификации пользователя
     *
     * @param {HTMLFormElement} authForm - Элемент формы
     * @param {Object} component - Данные компонента
     * @param {Object} elements - DOM-элементы формы
     */
    function handleIdentifyForm(authForm, component, elements)
    {
        authForm.addEventListener('submit', function(e)
        {
            e.preventDefault();
            const externalId = authForm.querySelector('input[name="external_id"]').value;
            const testId = new URLSearchParams(window.location.search).get('testId');

            BX.ajax.runAction('smartperftesting.Auth.identifyUser', {
                data: {
                    externalId: externalId,
                    testId: testId
                },
                signedParameters: component.signedParameters
            }).then(function (response)
            {
                if (response.data && response.data.status === 'success')
                {
                    if (response.data.manual_input_required)
                    {
                        elements.authForm.style.display = 'none';
                        if (elements.twoFactorSection)
                        {
                            elements.twoFactorSection.style.display = 'none';
                        }
                        elements.manualRegisterSection.style.display = 'block';
                        elements.manualRegisterForm.querySelector('input[name="external_id"]').value = response.data.external_id_for_manual_input || '';
                        showNotification(component.messages.SPT_AUTH_FORM_MANUAL_REGISTRATION_REQUIRED, 'alert');
                    }
                    else if (response.data.enable_two_factor_auth)
                    {
                        if (elements.authPrompt)
                        {
                            elements.authPrompt.style.display = 'none';
                        }
                        elements.authForm.style.display = 'none';
                        elements.manualRegisterSection.style.display = 'none';
                        elements.twoFactorSection.style.display = 'block';
                        elements.twoFactorForm.querySelector('input[name="external_id"]').value = externalId;
                        showNotification(component.messages.SPT_AUTH_FORM_CODE_SENT_TO_CHAT, 'success');
                    }
                    else
                    {
                        // ✅ Без 2FA - получаем токен и завершаем идентификацию
                        if (response.data.identification_token)
                        {
                            return BX.ajax.runAction('smartperftesting.Auth.completeIdentification', {
                                data: {
                                    identificationToken: response.data.identification_token
                                },
                                signedParameters: component.signedParameters
                            }).then(function (finalResponse)
                            {
                                if (finalResponse && finalResponse.data && finalResponse.data.status === 'success')
                                {
                                    window.location.reload();
                                }
                                else if (finalResponse && finalResponse.data && finalResponse.data.errors)
                                {
                                    finalResponse.data.errors.forEach(error => showNotification(error.message, 'error'));
                                }
                            });
                        }
                        else
                        {
                            // Fallback
                            window.location.reload();
                        }
                    }
                }
                else if (response.data && response.data.errors && Array.isArray(response.data.errors))
                {
                    response.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
                else if (response.data && response.data.message)
                {
                    showNotification(response.data.message, 'error');
                }
                else
                {
                    showNotification(component.messages.SMART_PERF_TESTING_GENERAL_ERROR_CLIENT_SIDE, 'error');
                }
            }).catch(function (response)
            {
                if (response)
                {
                    console.error('Error in identifyUser:', response);
                }
                handleAjaxErrors(response, component.messages);
            });
        });
    }

    /**
     * Обрабатывает генерацию нового кода 2FA
     *
     * @param {HTMLElement} generateNewCodeButton - Кнопка генерации кода
     * @param {Object} component - Данные компонента
     * @param {Object} elements - DOM-элементы формы
     */
    function handleGenerateNewCode(generateNewCodeButton, component, elements)
    {
        generateNewCodeButton.addEventListener('click', function()
        {
            const externalId = elements.twoFactorForm.querySelector('input[name="external_id"]').value;
            const testId = new URLSearchParams(window.location.search).get('testId');

            BX.ajax.runAction('smartperftesting.Auth.generateNewCode', {
                data: {
                    externalId: externalId,
                    testId: testId
                },
                signedParameters: component.signedParameters
            }).then(function (response)
            {
                if (response.data && response.data.status === 'success')
                {
                    showNotification(response.data.message || component.messages.SPT_AUTH_FORM_CODE_SENT_TO_CHAT, 'success');
                }
                else if (response.data && response.data.errors && Array.isArray(response.data.errors))
                {
                    response.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
                else
                {
                    showNotification(component.messages.SMART_PERF_TESTING_GENERAL_ERROR_CLIENT_SIDE, 'error');
                }
            }).catch(function (response)
            {
                if (response)
                {
                    console.error('Error in generateNewCode:', response);
                }
                handleAjaxErrors(response, component.messages);
            });
        });
    }

    /**
     * Обрабатывает отправку формы проверки кода 2FA
     *
     * @param {HTMLFormElement} twoFactorForm - Элемент формы 2FA
     * @param {Object} component - Данные компонента
     */
    function handle2FAForm(twoFactorForm, component)
    {
        twoFactorForm.addEventListener('submit', function(e)
        {
            e.preventDefault();
            const externalId = twoFactorForm.querySelector('input[name="external_id"]').value;
            const authCode = twoFactorForm.querySelector('input[name="auth_code"]').value;
            const testId = new URLSearchParams(window.location.search).get('testId');

            BX.ajax.runAction('smartperftesting.Auth.checkAuthCode', {
                data: {
                    externalId: externalId,
                    code: authCode,
                    testId: testId
                },
                signedParameters: component.signedParameters
            }).then(function (response)
            {
                if (response.data && response.data.status === 'success')
                {
                    // ✅ Получаем токен и завершаем идентификацию
                    if (response.data.identification_token)
                    {
                        return BX.ajax.runAction('smartperftesting.Auth.completeIdentification', {
                            data: {
                                identificationToken: response.data.identification_token
                            },
                            signedParameters: component.signedParameters
                        });
                    }
                    else
                    {
                        // Fallback на старое поведение
                        window.location.reload();
                    }
                }
                else if (response.data && response.data.errors && Array.isArray(response.data.errors))
                {
                    response.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
                else
                {
                    showNotification(component.messages.SMART_PERF_TESTING_GENERAL_ERROR_CLIENT_SIDE, 'error');
                }
            }).then(function (finalResponse)
            {
                // ✅ Завершение идентификации
                if (finalResponse && finalResponse.data && finalResponse.data.status === 'success')
                {
                    window.location.reload();
                }
                else if (finalResponse && finalResponse.data && finalResponse.data.errors)
                {
                    finalResponse.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
            }).catch(function (response)
            {
                if (response)
                {
                    console.error('Error in checkAuthCode:', response);
                }
                handleAjaxErrors(response, component.messages);
            });
        });
    }

    /**
     * Обрабатывает отправку формы ручной регистрации
     *
     * @param {HTMLFormElement} manualRegisterForm - Элемент формы регистрации
     * @param {Object} component - Данные компонента
     */
    function handleManualRegisterForm(manualRegisterForm, component)
    {
        manualRegisterForm.addEventListener('submit', function(e)
        {
            e.preventDefault();
            // externalId больше НЕ передаётся - он берётся из сессии на сервере (безопасность)
            const name = manualRegisterForm.querySelector('input[name="name"]').value;
            const lastName = manualRegisterForm.querySelector('input[name="last_name"]').value;
            const email = manualRegisterForm.querySelector('input[name="email"]').value;
            const testId = new URLSearchParams(window.location.search).get('testId');

            BX.ajax.runAction('smartperftesting.Auth.saveManualUserData', {
                data: {
                    // externalId НЕ передаётся - берётся из сессии
                    name: name,
                    lastName: lastName,
                    email: email,
                    testId: testId
                },
                signedParameters: component.signedParameters
            }).then(function (response)
            {
                if (response.data && response.data.status === 'success')
                {
                    // ✅ После сохранения данных получаем токен и завершаем идентификацию
                    if (response.data.identification_token)
                    {
                        return BX.ajax.runAction('smartperftesting.Auth.completeIdentification', {
                            data: {
                                identificationToken: response.data.identification_token
                            },
                            signedParameters: component.signedParameters
                        });
                    }
                    else
                    {
                        // Fallback
                        window.location.reload();
                    }
                }
                else if (response.data && response.data.errors && Array.isArray(response.data.errors))
                {
                    response.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
                else if (response.data && response.data.message)
                {
                    showNotification(response.data.message, 'error');
                }
                else
                {
                    showNotification(component.messages.SMART_PERF_TESTING_GENERAL_ERROR_CLIENT_SIDE, 'error');
                }
            }).then(function (finalResponse)
            {
                // ✅ Завершение идентификации после ручного ввода
                if (finalResponse && finalResponse.data && finalResponse.data.status === 'success')
                {
                    window.location.reload();
                }
                else if (finalResponse && finalResponse.data && finalResponse.data.errors)
                {
                    finalResponse.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
            }).catch(function (response)
            {
                if (response)
                {
                    console.error('Error in saveManualUserData:', response);
                }
                handleAjaxErrors(response, component.messages);
            });
        });
    }

    /**
     * Обрабатывает нажатие кнопки выхода
     *
     * @param {HTMLElement} logoutButton - Кнопка выхода
     * @param {Object} component - Данные компонента
     */
    function handleLogout(logoutButton, component)
    {
        logoutButton.addEventListener('click', function()
        {
            BX.ajax.runAction('smartperftesting.Auth.logout', {
                data: {},
                signedParameters: component.signedParameters
            }).then(function (response)
            {
                if (response.data && response.data.status === 'success')
                {
                    window.location.reload();
                }
                else if (response.data && response.data.errors && Array.isArray(response.data.errors))
                {
                    response.data.errors.forEach(error => showNotification(error.message, 'error'));
                }
                else if (response.data && response.data.message)
                {
                    showNotification(response.data.message, 'error');
                }
                else
                {
                    showNotification(component.messages.SMART_PERF_TESTING_GENERAL_ERROR_CLIENT_SIDE, 'error');
                }
            }).catch(function (response)
            {
                if (response)
                {
                    console.error('Error in logout:', response);
                }
                handleAjaxErrors(response, component.messages);
            });
        });
    }

    /**
     * Инициализация формы авторизации
     */
    BX.ready(function()
    {
        // Получаем данные компонента из глобальной переменной
        const component = window.smartPerfTestingAuthFormComponent;
        if (!component)
        {
            return;
        }

        // Получаем DOM-элементы
        const elements = {
            authForm: document.querySelector('.spt-auth-form'),
            authPrompt: document.querySelector('.spt-auth-prompt'),
            twoFactorSection: document.querySelector('.spt-2fa-section'),
            manualRegisterSection: document.querySelector('.spt-manual-register-section'),
            twoFactorForm: document.querySelector('.spt-2fa-form'),
            manualRegisterForm: document.querySelector('.spt-manual-register-form'),
            logoutButton: document.querySelector('.spt-logout-button'),
            generateNewCodeButton: document.querySelector('.spt-generate-new-code-button'),
        };

        // Инициализация обработчиков форм
        if (elements.authForm)
        {
            handleIdentifyForm(elements.authForm, component, elements);
        }

        if (elements.generateNewCodeButton && elements.twoFactorForm)
        {
            handleGenerateNewCode(elements.generateNewCodeButton, component, elements);
        }

        if (elements.twoFactorForm)
        {
            handle2FAForm(elements.twoFactorForm, component);
        }

        if (elements.manualRegisterForm)
        {
            handleManualRegisterForm(elements.manualRegisterForm, component);
        }

        if (elements.logoutButton)
        {
            handleLogout(elements.logoutButton, component);
        }

        // Проверка необходимости показа формы ручной регистрации при загрузке страницы
        if (component.manualInputRequired && !component.isUserIdentified)
        {
            if (elements.authForm)
            {
                elements.authForm.style.display = 'none';
            }
            if (elements.twoFactorSection)
            {
                elements.twoFactorSection.style.display = 'none';
            }
            if (elements.manualRegisterSection)
            {
                elements.manualRegisterSection.style.display = 'block';
            }
            if (elements.manualRegisterForm && component.externalUserId)
            {
                elements.manualRegisterForm.querySelector('input[name="external_id"]').value = component.externalUserId;
            }
            showNotification(component.messages.SPT_AUTH_FORM_MANUAL_REGISTRATION_REQUIRED, 'alert');
        }
    });
})();

