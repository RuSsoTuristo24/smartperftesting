/**
 * ====================================================================
 * КОМПОНЕНТ ПРОХОЖДЕНИЯ ТЕСТА - Smart Performance Testing
 * ====================================================================
 * 
 * Этот файл содержит всю клиентскую логику для прохождения теста:
 * - Инициализация и управление состоянием теста
 * - Обработка вопросов разных типов (SINGLE, MULTI, FREE)
 * - Два режима проверки: batch (проверка в конце) и instant (мгновенная проверка)
 * - Таймер обратного отсчета
 * - Отображение результатов теста
 * 
 * Основные экраны:
 * - test-start-screen: Стартовый экран с кнопкой "Начать тестирование"
 * - test-question-screen: Экран с вопросом и вариантами ответов
 * - test-result-screen: Экран с результатами теста
 * ====================================================================
 */

// Языковые сообщения загружаются из lang-файла через template.php
// Все текстовые строки находятся в templates/.default/lang/ru/template.php

/**
 * ====================================================================
 * ГЛАВНЫЙ ОБЪЕКТ SmartTest
 * ====================================================================
 * Содержит все методы и состояние для управления прохождением теста
 */
const SmartTest = {
    // ========== СВОЙСТВА СОСТОЯНИЯ ==========
    testId: 0,                      // ID текущего теста
    attemptId: 0,                    // ID текущей попытки прохождения
    currentQuestion: null,           // Объект текущего вопроса (ID, TEXT, TYPE, OPTIONS)
    checkMode: 'batch',             // Режим проверки: 'batch' (в конце) или 'instant' (мгновенно)
    isAnswerCorrect: false,         // Флаг правильности ответа (для режима instant)
    attemptCount: 0,                 // Счетчик попыток ответа на текущий вопрос
    externalUserId: 0,               // ID внешнего пользователя (из сессии)
    isAdmin: false,                  // Является ли пользователь администратором
    dateStart: null,                 // Время начала теста (Unix timestamp в миллисекундах)
    testDuration: 0,                 // Длительность теста в минутах (0 = без ограничений)
    countdownInstance: null,         // Экземпляр BX.UI.Countdown (для строгого режима)
    timerIntervalId: null,           // ID setInterval для режима штрафов
    allowedIncorrectAttempts: 3,     // Максимальное количество неправильных попыток
    showAiComments: 'Y',             // Показывать комментарии AI во время прохождения ('Y'/'N')
    showAiCommentsInResults: 'Y',    // Показывать комментарии AI в результатах ('Y'/'N')
    questionStatuses: [],            // Массив статусов всех вопросов (для навигации)
    isLoading: false,                // Флаг загрузки (для блокировки кнопок во время AJAX-запросов)
    isReadOnly: false,                // Флаг режима только для просмотра (для отвеченных/проваленных вопросов)
    
    /**
     * ========== ИНИЦИАЛИЗАЦИЯ КОМПОНЕНТА ==========
     * Вызывается при загрузке страницы (BX.ready)
     * 
     * Что делает:
     * - Читает параметры из data-атрибутов контейнера #smart-test-app
     * - Проверяет наличие активной попытки (attemptId)
     * - Показывает стартовый экран или возобновляет тест
     * - Инициализирует обработчики событий
     * 
     * Где выводит:
     * - test-start-screen: если нет активной попытки
     * - test-question-screen: если есть активная попытка (через resumeTest)
     */
    init: function() {
        const container = document.getElementById('smart-test-app');
        if (container) {
            this.testId = container.dataset.testId;
            this.attemptId = parseInt(container.dataset.activeAttemptId) || 0; // Инициализация attemptId
            this.externalUserId = parseInt(container.dataset.externalUserId) || 0; 
            this.isAdmin = container.dataset.isAdmin === 'true'; // Инициализация is_admin
            this.checkMode = container.dataset.checkMode || 'batch';
            this.allowedIncorrectAttempts = parseInt(container.dataset.allowedIncorrectAttempts) || 3; // Инициализация (для FREE вопросов)
            this.showAiComments = container.dataset.showAiComments || 'Y'; // Инициализация
            this.showAiCommentsInResults = container.dataset.showAiCommentsInResults || 'Y'; // Инициализация
            this.quotaExceeded = container.dataset.quotaExceeded === 'true'; // Инициализация флага исчерпанной квоты
            // this.isTwoFactorEnabled = container.dataset.enableTwoFactorAuth || 'N'; // Удалено
            
            // Логика идентификации теперь в public/pass/index.php
            // Если код дошел сюда, пользователь уже идентифицирован
            if (this.externalUserId > 0) {
                if (this.attemptId > 0)
                {
                    this.resumeTest();
                }
                else
                {
                    document.getElementById('test-start-screen').style.display = 'block';
                    // Блокируем кнопку, если квота исчерпана
                    if (this.quotaExceeded) {
                        const startButton = document.querySelector('#test-start-screen button[onclick="SmartTest.start()"]');
                        if (startButton) {
                            startButton.disabled = true;
                            startButton.classList.add('ui-btn-disabled');
                            startButton.style.pointerEvents = 'none';
                            startButton.style.opacity = '0.6';
                        }
                    }
                }
            }
            else
            {
                // Этого блока не должно быть, так как public/pass/index.php должен был перенаправить
                // Но на всякий случай, чтобы избежать ошибок JS, если вдруг не перенаправило
                window.location.href = '/smartperftesting/auth/';
            }

            // initEventHandlers() теперь содержит только обработчики, не связанные с аутентификацией
            this.initEventHandlers(); 
        }
    },
    
    // setupIdentifyScreen: function() { ... } // Удалено

    /**
     * ========== ИНИЦИАЛИЗАЦИЯ ОБРАБОТЧИКОВ СОБЫТИЙ ==========
     * Назначает обработчики кликов на кнопки
     * (В текущей версии обработчики назначены через onclick в HTML)
     */
    initEventHandlers: function() {
        // Обработчики аутентификации удалены, так как она централизована
    },
    
    /**
     * ========== ВЫЧИСЛЕНИЕ ОСТАВШЕГОСЯ ВРЕМЕНИ ==========
     * Вычисляет оставшееся время в секундах на основе времени начала и длительности теста
     * 
     * @return {number} Оставшееся время в секундах (0, если время истекло)
     */
    calculateRemainingSeconds: function() {
        if (!this.dateStart || this.testDuration <= 0) {
            return 0;
        }

        const currentTime = new Date().getTime();
        const elapsedMilliseconds = currentTime - this.dateStart;
        const remainingMilliseconds = (this.testDuration * 60 * 1000) - elapsedMilliseconds;

        return Math.max(0, Math.floor(remainingMilliseconds / 1000));
    },

    /**
     * ========== ЗАПУСК ТАЙМЕРА ОБРАТНОГО ОТСЧЕТА ==========
     * Инициализирует стандартный Bitrix UI компонент таймера обратного отсчета
     * 
     * Использует: BX.UI.Countdown (ui.countdown)
     * 
     * Где выводит:
     * - timer-display: элемент в шапке карточки теста (#timer-display)
     * 
     * Формат отображения: MM:SS (например, "05:30") - автоматически форматируется компонентом
     */
    startTimer: function() {
        if (this.testDuration <= 0) {
            return; // Таймер не нужен, если длительность 0 или меньше
        }

        this.stopTimer(); // Останавливаем предыдущий таймер, если есть

        const timerNode = document.getElementById('timer-display');
        if (!timerNode) {
            return;
        }

        // Режим с просрочкой и штрафами: свой таймер, показывающий время "в минус"
        if (this.allowOverdueWithPenalty === 'Y') {
            const self = this;
            this.penaltyNotified = this.penaltyNotified || false;

            this.timerIntervalId = setInterval(function() {
                if (!self.dateStart || self.testDuration <= 0) {
                    timerNode.innerHTML = '--:--';
                    return;
                }

                const now = Date.now();
                const deadline = self.dateStart + self.testDuration * 60 * 1000;
                const diffMs = deadline - now;
                const isOverdue = diffMs < 0;

                let totalSeconds = Math.floor(Math.abs(diffMs) / 1000);
                const minutes = Math.floor(totalSeconds / 60);
                const seconds = totalSeconds % 60;
                const prefix = isOverdue ? '-' : '';

                timerNode.textContent =
                    prefix +
                    String(minutes).padStart(2, '0') + ':' +
                    String(seconds).padStart(2, '0');

                if (isOverdue && !self.penaltyNotified) {
                    self.penaltyNotified = true;
                    BX.UI.Notification.Center.notify({
                        content: BX.message('SMART_TEST_TIME_OVER_PENALTY_MODE')
                            || 'Время вышло. Тест продолжается, за каждые 10 минут просрочки будет снят 1 балл.'
                    });
                }
            }, 1000);

            return;
        }

        // Строгий режим: стандартный обратный отсчёт и авто-завершение
        const remainingSeconds = this.calculateRemainingSeconds();
        if (remainingSeconds <= 0) {
            this.finishTestClient(); // Время уже истекло
            return;
        }

        // Инициализируем стандартный Bitrix UI компонент таймера
        this.countdownInstance = new BX.UI.Countdown({
            seconds: remainingSeconds,
            node: timerNode,
            showIcon: false, // Не показываем иконку, так как у нас свой стиль
            showMinutes: true, // Форматируем как MM:SS
            interval: 1000, // Обновление каждую секунду
            needStartImmediately: true, // Запускаем сразу
            hideAfterEnd: false, // Не скрываем после завершения
            onTimerEnd: function() {
                // Колбэк вызывается при достижении нуля
                SmartTest.finishTestClient();
            }
        });
    },

    /**
     * ========== ОСТАНОВКА ТАЙМЕРА ==========
     * Останавливает таймер обратного отсчета
     */
    stopTimer: function() {
        if (this.timerIntervalId) {
            clearInterval(this.timerIntervalId);
            this.timerIntervalId = null;
        }

        if (this.countdownInstance) {
            // У стандартного компонента нет явного метода stop, но можно уничтожить экземпляр
            // Очищаем содержимое узла
            const timerNode = document.getElementById('timer-display');
            if (timerNode) {
                timerNode.innerHTML = '--:--';
            }
            this.countdownInstance = null;
        }
    },


    /**
     * ========== ЗАВЕРШЕНИЕ ТЕСТА ПО ТАЙМЕРУ (КЛИЕНТ) ==========
     * Вызывается автоматически, когда время теста истекло
     * 
     * Что делает:
     * - Останавливает таймер
     * - Скрывает экран вопроса
     * - Отправляет AJAX-запрос на сервер для завершения теста
     * - При успехе вызывает finishInstant() для отображения результатов
     * 
     * Где выводит:
     * - test-result-screen: через finishInstant() после получения результатов
     */
    finishTestClient: function() {
        this.stopTimer();
        document.getElementById('test-question-screen').style.display = 'none';
        
        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'finishTestByTimer', {
            mode: 'class',
            data: {
                attemptId: this.attemptId
            }
        }).then(function(response) {
            if (response.status === 'success') {
                // Ожидаем, что бэкенд вернёт результат попытки в response.data.result
                if (response.data && response.data.result)
                {
                    SmartTest.finishInstant(response.data.result, response.data.was_timed_out);
                }
                else
                {
                    // Если по какой‑то причине результат не пришёл, пробуем загрузить его через showFinishedResults
                    SmartTest.showFinishedResults(SmartTest.attemptId);
                }
            }
            else
            {
                BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_TIMER_FINISH') });
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_NETWORK') + ' ' + BX.message('SMART_TEST_ERROR_TIMER_FINISH') });
        });
    },
    
    /**
     * ========== ПОКАЗ ЗАВЕРШЕННЫХ РЕЗУЛЬТАТОВ ==========
     * Используется для отображения результатов уже завершенного теста
     * (например, при переходе по ссылке на результаты)
     * 
     * Что делает:
     * - Скрывает все экраны кроме экрана результатов
     * - Загружает данные попытки через AJAX
     * - Если тест завершен, показывает результаты через finishInstant()
     * - Если тест не завершен, показывает сообщение об ошибке
     * 
     * Где выводит:
     * - test-result-screen: экран с результатами или сообщением об ошибке
     */
    showFinishedResults: function(attemptId) {
        document.getElementById('test-start-screen').style.display = 'none';
        document.getElementById('test-question-screen').style.display = 'none';
        
        const resultScreen = document.getElementById('test-result-screen');
        resultScreen.style.display = 'block';
        
        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'resumeTest', {
            mode: 'class',
            data: {
                attemptId: attemptId
            }
        }).then(function(response) {
            if (response.status === 'success' && response.data && response.data.is_finished) {
                SmartTest.finishInstant(response.data.result, response.data.was_timed_out);
                // Прокрутка вверх уже будет выполнена в finishInstant
            } else if (response.status === 'success' && response.data && !response.data.is_finished) {
                // Если тест еще не завершен, но мы в этом блоке, значит что-то пошло не так при попытке загрузить результаты
                resultScreen.innerHTML = '<div><h3 style="text-align: center;">' + BX.message('SMART_TEST_COMPLETE') + '</h3><p style="text-align: center;">' + BX.message('SMART_TEST_RESULTS_UNAVAILABLE') + '</p><div style="text-align: center;"><a href="/smartperftesting/" class="btn btn-primary">' + BX.message('SMART_TEST_BACK_TO_LIST') + '</a></div></div>';
                // Прокрутка вверх страницы для показа сообщения с самого начала
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            else {
                resultScreen.innerHTML = '<div><h3 style="text-align: center;">' + BX.message('SMART_TEST_COMPLETE') + '</h3><p style="text-align: center;">' + BX.message('SMART_TEST_RESULTS_UNAVAILABLE') + '</p><div style="text-align: center;"><a href="/smartperftesting/" class="btn btn-primary">' + BX.message('SMART_TEST_BACK_TO_LIST') + '</a></div></div>';
                // Прокрутка вверх страницы для показа сообщения с самого начала
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_LOAD_RESULTS') });
            // Возвращаемся на стартовый экран в случае критической ошибки загрузки
            document.getElementById('test-result-screen').style.display = 'none';
            // SmartTest.setupIdentifyScreen(); // Удалено
            document.getElementById('test-start-screen').style.display = 'block'; // Возвращаемся на стартовый экран
        });
    },
    
    // processIdentify: function() { ... } // Удалено
    // requestAuthCode: function() { ... } // Удалено
    // checkAuthCode: function() { ... } // Удалено
    // saveManualUserData: function() { ... } // Удалено
    // handleSuccessfulIdentification: function(userData, activeAttemptId) { ... } // Удалено
    // toggleLoadingButtons: function(isLoading) { ... } // Удалено

    /**
     * ========== ВОЗОБНОВЛЕНИЕ ПРЕРВАННОГО ТЕСТА ==========
     * Вызывается при инициализации, если есть активная попытка (attemptId > 0)
     * 
     * Что делает:
     * - Показывает экран вопроса с индикатором загрузки
     * - Загружает состояние теста с сервера
     * - Если тест завершен, показывает результаты
     * - Если тест не завершен, показывает текущий вопрос и запускает таймер
     * 
     * Где выводит:
     * - test-question-screen: экран с вопросом
     * - test-result-screen: если тест уже завершен
     */
    resumeTest: function() {
        document.getElementById('test-start-screen').style.display = 'none';
        document.getElementById('test-result-screen').style.display = 'none';
        
        document.getElementById('test-question-screen').style.display = 'block';
        document.getElementById('question-text').innerText = BX.message('SMART_TEST_LOADING');
        
        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'resumeTest', {
            mode: 'class',
            data: {
                attemptId: this.attemptId
            }
        }).then(function(response) {
            if (response.status === 'success' && response.data)
            {
                if (response.data.is_finished)
                {
                    SmartTest.finishInstant(response.data.result, response.data.was_timed_out);
                }
                else
                {
                    SmartTest.dateStart = (response.data.date_start_ts ? response.data.date_start_ts * 1000 : new Date(response.data.date_start).getTime());
                    SmartTest.testDuration = response.data.test_duration;
                    SmartTest.allowOverdueWithPenalty = response.data.allow_overdue_with_penalty === 'Y' ? 'Y' : 'N';
                    // Для FREE: если включены безлимитные попытки, используем -1, иначе ALLOWED_INCORRECT_ATTEMPTS
                    if (response.data.unlimited_free_attempts === 'Y')
                    {
                        SmartTest.allowedIncorrectAttempts = -1;
                    }
                    else
                    {
                        SmartTest.allowedIncorrectAttempts = response.data.allowed_incorrect_attempts; // для FREE
                    }
                    SmartTest.showAiComments = response.data.show_ai_comments;
                    SmartTest.showAiCommentsInResults = response.data.show_ai_comments_in_results;
                    // Получаем attempts_count из ответа сервера
                    SmartTest.attemptCount = response.data.attempts_count || 0;
                    
                    // Обновляем состояние на основе ответа сервера ДО рендеринга
                    SmartTest.isReadOnly = response.data.is_read_only || false;
                    
                    // Обновляем статусы вопросов ДО рендеринга, чтобы renderQuestion мог восстановить состояние
                    if (response.data.statuses && Array.isArray(response.data.statuses)) {
                        SmartTest.questionStatuses = response.data.statuses;
                    }
                    
                    // Рендерим вопрос (внутри renderQuestion вызывается renderAttemptsInfo и updateControlsState)
                    // renderQuestion сам восстановит isAnswerCorrect из questionStatuses
                    SmartTest.renderQuestion(response.data.question);
                    SmartTest.startTimer();
                    // Обновляем прогресс-бар по данным из ответа
                    SmartTest.loadProgressBar(response.data.statuses);
                }
            }
            else
            {
                BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_RESUME') });
                document.getElementById('test-question-screen').style.display = 'none';
                window.location.href = '/smartperftesting/';
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_NETWORK') + ' ' + BX.message('SMART_TEST_ERROR_RESUME') });
            document.getElementById('test-question-screen').style.display = 'none';
            window.location.href = '/smartperftesting/';
        });
    },
    
    /**
     * ========== НАЧАЛО НОВОГО ТЕСТА ==========
     * Вызывается при нажатии кнопки "Начать тестирование" на стартовом экране
     * 
     * Что делает:
     * - Проверяет наличие externalUserId (только для локальной проверки)
     * - Отправляет AJAX-запрос на создание новой попытки
     * - Получает первый вопрос и настройки теста
     * - Запускает таймер и показывает первый вопрос
     * 
     * Где выводит:
     * - test-question-screen: экран с первым вопросом
     */
    start: function() {
        if (!this.externalUserId) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_USER_NOT_IDENTIFIED') });
            window.location.href = '/smartperftesting/auth/';
            return;
        }
        
        // Проверяем, не исчерпана ли квота
        if (this.quotaExceeded) {
            BX.UI.Notification.Center.notify({ 
                content: BX.message('SMART_TEST_QUOTA_EXCEEDED_TITLE') || 'Попытки прохождения теста исчерпаны. Обратитесь к администратору для получения дополнительных попыток.' 
            });
            window.location.href = '/smartperftesting/';
            return;
        }
        
        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'startTest', {
            mode: 'class',
            data: {
                testId: this.testId
            }
        }).then(function(response) {
            if (response.status === 'success' && response.data) {
                SmartTest.attemptId = response.data.attempt_id;
                const question = response.data.first_question || response.data.question;
                if (question) {
                    SmartTest.dateStart = (response.data.date_start_ts ? response.data.date_start_ts * 1000 : new Date(response.data.date_start).getTime());
                    SmartTest.testDuration = response.data.test_duration;
                    SmartTest.allowOverdueWithPenalty = response.data.allow_overdue_with_penalty === 'Y' ? 'Y' : 'N';
                    // Для FREE: если включены безлимитные попытки, используем -1, иначе ALLOWED_INCORRECT_ATTEMPTS
                    if (response.data.unlimited_free_attempts === 'Y') {
                        SmartTest.allowedIncorrectAttempts = -1;
                    }
                else
                {
                        SmartTest.allowedIncorrectAttempts = response.data.allowed_incorrect_attempts; // для FREE
                    }
                    SmartTest.showAiComments = response.data.show_ai_comments;
                    SmartTest.showAiCommentsInResults = response.data.show_ai_comments_in_results;
                    // При старте нового теста attempts_count = 0
                    SmartTest.attemptCount = 0;
                    
                    // Обновляем статусы вопросов ДО рендеринга, чтобы renderQuestion мог восстановить состояние
                    if (response.data.statuses && Array.isArray(response.data.statuses)) {
                        SmartTest.questionStatuses = response.data.statuses;
                    }
                    
                    SmartTest.renderQuestion(question);
                    SmartTest.startTimer();
                    // Обновляем прогресс-бар по данным из ответа
                    SmartTest.loadProgressBar(response.data.statuses);
                }
                else
                {
                    BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_QUESTION_NOT_FOUND') });
                    // Если нет вопросов, возможно, стоит перенаправить на список тестов
                    window.location.href = '/smartperftesting/';
                }
            }
            else
            {
                let errorMsg = response.errors && response.errors.length > 0 ? response.errors[0].message : BX.message('SMART_TEST_ERROR_START_TEST');
                BX.UI.Notification.Center.notify({ content: errorMsg });
                // Также перенаправляем на список тестов или авторизацию при ошибке старта
                window.location.href = '/smartperftesting/';
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_NETWORK') + ' ' + BX.message('SMART_TEST_ERROR_START_TEST') });
            // Также перенаправляем на список тестов или авторизацию при сетевой ошибке
            window.location.href = '/smartperftesting/';
        });
    },

    /**
     * ========== ОТРИСОВКА ВОПРОСА ==========
     * Рендерит вопрос на экране с соответствующими вариантами ответов
     * 
     * Что делает:
     * - Скрывает стартовый экран, показывает экран вопроса
     * - Выводит текст вопроса (поддерживает Markdown через TEXT_HTML)
     * - Для SINGLE/MULTI: создает radio/checkbox элементы
     * - Для FREE: создает textarea для свободного ответа
     * - Сбрасывает состояние обратной связи и кнопок
     * - Инициализирует переключатели кода (если есть)
     * 
     * Где выводит:
     * - question-text: текст вопроса (поддержка Markdown)
     * - question-options: контейнер с вариантами ответов или textarea
     * - test-question-screen: весь экран вопроса
     * 
     * Типы вопросов:
     * - SINGLE: один вариант ответа (radio buttons)
     * - MULTI: несколько вариантов (checkboxes)
     * - FREE: свободный текст (textarea)
     */
    renderQuestion: function(question) {
        if (!question) {
            return; // Если вопроса нет, значит тест завершен
        }

        const isNewQuestion = !this.currentQuestion || this.currentQuestion.ID !== question.ID;
        
        this.currentQuestion = question;
        this.isLoading = false; // Сброс флага загрузки
        this.isReadOnly = false; // Сброс флага режима только для просмотра (будет установлен сервером при необходимости)
        
        // ВОССТАНОВЛЕНИЕ СОСТОЯНИЯ: Проверяем статус вопроса в массиве questionStatuses
        // Это важно при переключении между вопросами через прогресс-бар
        this.isAnswerCorrect = false;
        if (this.questionStatuses && this.questionStatuses.length > 0) {
            const statusObj = this.questionStatuses.find(function(s) {
                return Number(s.question_id) === Number(question.ID);
            });
            if (statusObj) {
                // Проверяем статус 'ANSWERED' или наличие флага is_correct
                if (statusObj.status === 'ANSWERED' || statusObj.status === 'ANSWERED_CORRECT' || statusObj.is_correct === true) {
                    this.isAnswerCorrect = true;
                }
            }
        }
        
        // attemptCount теперь управляется сервером и приходит в ответах AJAX
        // Не сбрасываем его здесь, так как он может быть передан из сервера

        document.getElementById('test-start-screen').style.display = 'none';
        document.getElementById('test-question-screen').style.display = 'block';
        
        // Вывод текста вопроса (поддержка Markdown через TEXT_HTML)
        let questionText = question.TEXT_HTML || question.TEXT;
        
        document.getElementById('question-text').innerHTML = questionText;
        
        // Таймер обновляется автоматически через BX.UI.Countdown

        // Инициализация переключателей кода (для вопросов с примерами кода)
        this.initCodeToggles();
        
        const optionsContainer = document.getElementById('question-options');
        optionsContainer.innerHTML = ''; // Очистка предыдущих вариантов
        
        const feedbackDiv = document.getElementById('instant-feedback');
        if (feedbackDiv) {
            feedbackDiv.style.display = 'none';
        }

        const skipBtn = document.getElementById('skip-question-btn');
        const skipWarning = document.getElementById('skip-warning');
        if (skipBtn) {
            skipBtn.style.display = 'none';
        }
        if (skipWarning) {
            skipWarning.style.display = 'none';
        }

        // Обновляем информацию о количестве попыток только в режиме активного вопроса
        this.renderAttemptsInfo();

        if (question.TYPE === 'SINGLE' || question.TYPE === 'MULTI') {
            if (question.OPTIONS && question.OPTIONS.length > 0) {
                const inputType = (question.TYPE === 'SINGLE') ? 'radio' : 'checkbox';
                const inputName = (question.TYPE === 'SINGLE') ? 'answer' : 'answer[]';

                question.OPTIONS.forEach(function(opt) {
                    const div = document.createElement('div');
                    div.className = 'form-check mb-2';
                    div.innerHTML = `
                        <input class="form-check-input" type="${inputType}" name="${inputName}" id="opt_${opt.ID}" value="${opt.ID}">
                        <label class="form-check-label" for="opt_${opt.ID}">
                            ${BX.util.htmlspecialchars(opt.TEXT)}
                        </label>
                    `;
                    optionsContainer.appendChild(div);
                });
            }
            else
            {
                BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_NO_OPTIONS') });
            }
        } else if (question.TYPE === 'FREE') {
            const div = document.createElement('div');
            div.className = 'form-group';
            div.innerHTML = `
                <textarea class="form-control" id="free_answer" rows="4" placeholder="${BX.message('SMART_TEST_ENTER_YOUR_ANSWER')}"></textarea>
            `;
            optionsContainer.appendChild(div);

            // Авторасширяемое поле ввода без ограничения по максимальной высоте
            const textarea = div.querySelector('#free_answer');
            SmartTest.initAutoGrowingTextarea(textarea);
        }
        
        // Обновляем состояние кнопок и полей ввода на основе текущего состояния
        this.updateControlsState();
    },

    /**
     * ========== ПОЛУЧЕНИЕ ТЕКУЩЕГО ОТВЕТА ПОЛЬЗОВАТЕЛЯ ==========
     * Извлекает выбранный/введенный ответ из DOM
     * 
     * Возвращает:
     * - SINGLE: ID выбранного варианта (строка) или null
     * - MULTI: массив ID выбранных вариантов или пустой массив
     * - FREE: текст из textarea или пустая строка
     */
    getCurrentAnswer: function() {
        let answer = null;
        if (!this.currentQuestion) return null;
        const questionType = this.currentQuestion.TYPE;

        if (questionType === 'SINGLE') {
            const selected = document.querySelector('input[name="answer"]:checked');
            answer = selected ? selected.value : null;
        } else if (questionType === 'MULTI') {
            answer = Array.from(document.querySelectorAll('input[name="answer[]"]:checked'))
                            .map(checkbox => checkbox.value);
        } else if (questionType === 'FREE') {
            answer = document.getElementById('free_answer').value;
        }
        return answer;
    },

    /**
     * ========== БЛОКИРОВКА ПОЛЕЙ ВВОДА ДЛЯ ОТВЕЧЕННЫХ ВОПРОСОВ ==========
     * Блокирует все поля ввода (input, textarea) для текущего вопроса
     */
    lockQuestionInputs: function() {
        const questionType = this.currentQuestion ? this.currentQuestion.TYPE : null;
        const optionsContainer = document.getElementById('question-options');
        if (!optionsContainer) return;

        if (questionType === 'SINGLE' || questionType === 'MULTI') {
            const inputs = optionsContainer.querySelectorAll('input[type="radio"], input[type="checkbox"]');
            inputs.forEach(function(input) {
                input.disabled = true;
            });
        } else if (questionType === 'FREE') {
            const textarea = document.getElementById('free_answer');
            if (textarea) {
                textarea.disabled = true;
            }
        }
    },

    /**
     * ========== РАЗБЛОКИРОВКА ПОЛЕЙ ВВОДА ==========
     * Разблокирует все поля ввода для текущего вопроса
     */
    unlockQuestionInputs: function() {
        const questionType = this.currentQuestion ? this.currentQuestion.TYPE : null;
        const optionsContainer = document.getElementById('question-options');
        if (!optionsContainer) return;

        if (questionType === 'SINGLE' || questionType === 'MULTI') {
            const inputs = optionsContainer.querySelectorAll('input[type="radio"], input[type="checkbox"]');
            inputs.forEach(function(input) {
                input.disabled = false;
            });
        } else if (questionType === 'FREE') {
            const textarea = document.getElementById('free_answer');
            if (textarea) {
                textarea.disabled = false;
            }
        }
    },

    /**
     * ========== ЦЕНТРАЛИЗОВАННОЕ УПРАВЛЕНИЕ СОСТОЯНИЕМ КНОПОК И ПОЛЕЙ ВВОДА ==========
     * Единый метод для управления состоянием всех элементов управления на основе текущего состояния
     * 
     * Правила:
     * - Если isLoading === true: кнопки "Проверить" и "Следующий" заблокированы, текст кнопки "Проверить" = "Проверка..."
     * - Если isAnswerCorrect === true или попытки исчерпаны: кнопка "Проверить" заблокирована, поля ввода заблокированы
     * - Если isReadOnly === true: поля ввода заблокированы, кнопка "Проверить" заблокирована
     * - В остальных случаях: кнопки и поля ввода активны
     */
    updateControlsState: function() {
        // Работаем только в режиме instant
        if (this.checkMode !== 'instant') {
            return;
        }

        if (!this.currentQuestion) {
            return;
        }

        const checkBtn = document.getElementById('check-answer-btn');
        const nextBtn = document.getElementById('next-question-btn');
        const checkBtnTextInner = checkBtn ? checkBtn.querySelector('.ui-btn-text-inner') : null;

        // Проверяем, исчерпаны ли попытки
        let isAttemptsExhausted = false;
        const questionType = this.currentQuestion.TYPE;

        if (questionType === 'FREE') {
            if (this.allowedIncorrectAttempts >= 0 && this.attemptCount > this.allowedIncorrectAttempts) {
                isAttemptsExhausted = true;
            }
        } else if (questionType === 'SINGLE' || questionType === 'MULTI') {
            // Для SINGLE/MULTI — всегда максимум одна попытка
            if (this.attemptCount >= 1) {
                isAttemptsExhausted = true;
            }
        }

        // Управление кнопкой "Проверить ответ"
        if (checkBtn) {
            checkBtn.style.display = '';
            
            if (this.isLoading) {
                // Во время загрузки: блокируем кнопку и меняем текст
                checkBtn.classList.add('--disabled');
                checkBtn.disabled = true;
                if (checkBtnTextInner) {
                    checkBtnTextInner.textContent = BX.message('SMART_TEST_CHECKING');
                }
            } else if (this.isAnswerCorrect || isAttemptsExhausted || this.isReadOnly) {
                // Ответ правильный, попытки исчерпаны или режим только для просмотра: блокируем кнопку
                checkBtn.classList.add('--disabled');
                checkBtn.disabled = true;
                if (checkBtnTextInner) {
                    checkBtnTextInner.textContent = BX.message('SMART_TEST_CHECK_ANSWER');
                }
            } else {
                // В остальных случаях: разблокируем кнопку
                checkBtn.classList.remove('--disabled');
                checkBtn.disabled = false;
                if (checkBtnTextInner) {
                    checkBtnTextInner.textContent = BX.message('SMART_TEST_CHECK_ANSWER');
                }
            }
        }

        // Управление кнопкой "Следующий вопрос" / "Завершить тест"
        if (nextBtn) {
            nextBtn.style.display = '';
            const nextBtnTextInner = nextBtn.querySelector('.ui-btn-text-inner');
            
            // Проверяем, есть ли еще доступные вопросы
            const hasAvailable = this.hasAvailableQuestions();
            
            if (this.isLoading) {
                // Во время загрузки: блокируем кнопку (защита от race condition)
                nextBtn.classList.add('--disabled');
                nextBtn.disabled = true;
            } else {
                // В остальных случаях: всегда активна (включая режим просмотра isReadOnly)
                // isReadOnly влияет только на редактирование (поля ввода, кнопка "Проверить"),
                // но не на возможность перехода к следующему вопросу или завершения теста
                nextBtn.classList.remove('--disabled');
                nextBtn.disabled = false;
            }
            
            // Меняем текст и стиль кнопки в зависимости от наличия доступных вопросов
            if (nextBtnTextInner) {
                if (hasAvailable) {
                    // Кнопка "Следующий вопрос" - обычный стиль
                    nextBtnTextInner.textContent = BX.message('SMART_TEST_NEXT_QUESTION') || 'Следующий вопрос';
                    // Убираем стиль завершения, возвращаем обычный стиль
                    nextBtn.classList.remove('--style-filled-success');
                    nextBtn.classList.add('--style-filled');
                    // Меняем размер обратно на md
                    nextBtn.classList.remove('ui-btn-lg');
                    nextBtn.classList.add('ui-btn-md');
                } else {
                    // Кнопка "Завершить тест" - зеленый стиль успеха и больший размер
                    nextBtnTextInner.textContent = BX.message('SMART_TEST_FINISH_TEST') || 'Завершить тест';
                    // Меняем стиль на успешный (зеленый)
                    nextBtn.classList.remove('--style-filled');
                    nextBtn.classList.add('--style-filled-success');
                    // Увеличиваем размер кнопки
                    nextBtn.classList.remove('ui-btn-md');
                    nextBtn.classList.add('ui-btn-lg');
                }
            }
        }

        // Управление полями ввода
        // Блокируем, если: идет загрузка, ответ правильный, попытки исчерпаны или режим только для просмотра
        if (this.isLoading || this.isAnswerCorrect || isAttemptsExhausted || this.isReadOnly) {
            this.lockQuestionInputs();
        } else {
            this.unlockQuestionInputs();
        }
    },

    /**
     * ========== ОБРАБОТКА НАЖАТИЯ КНОПКИ "ДАЛЕЕ" / "ПРОВЕРИТЬ ОТВЕТ" ==========
     * Маршрутизирует действие в зависимости от режима проверки
     * 
     * Режимы:
     * - instant: если ответ правильный -> переход к следующему вопросу
     *            если ответ неправильный -> проверка ответа
     * - batch: сохранение ответа и переход к следующему вопросу
     */
    nextStep: function() {
        // Для режима instant используется отдельная кнопка checkAnswerInstant
        // Эта функция используется только для режима batch
        if (this.checkMode === 'instant') {
            // В режиме instant не должно вызываться через nextStep
            return;
        }
        else
        {
            this.saveAnswerBatch();
        }
    },

    /**
     * ========== МГНОВЕННАЯ ПРОВЕРКА ОТВЕТА (РЕЖИМ INSTANT) ==========
     * Проверяет ответ сразу после ввода (без перехода к следующему вопросу)
     * 
     * Что делает:
     * - Валидирует наличие ответа
     * - Отправляет AJAX-запрос на проверку
     * - Получает результат (правильный/неправильный) и комментарий
     * - Показывает обратную связь через showInstantFeedback()
     * 
     * Где выводит:
     * - instant-feedback: блок с результатом проверки (через showInstantFeedback)
     * - Кнопка: меняет текст на "Следующий вопрос" для FREE вопросов с AI комментариями
     */
    checkAnswerInstant: function() {
        // Проверяем, заблокирована ли кнопка (попытки исчерпаны или ответ уже правильный)
        const checkBtn = document.getElementById('check-answer-btn');
        if (checkBtn && (checkBtn.disabled || checkBtn.classList.contains('--disabled'))) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_NO_MORE_ATTEMPTS') });
            return;
        }
        
        // Проверяем, не исчерпаны ли попытки
        const questionType = this.currentQuestion.TYPE;
        let isAttemptsExhausted = false;

        if (questionType === 'FREE') {
            if (this.allowedIncorrectAttempts >= 0 && this.attemptCount > this.allowedIncorrectAttempts) {
                isAttemptsExhausted = true;
            }
        } else if (questionType === 'SINGLE' || questionType === 'MULTI') {
            // Для SINGLE/MULTI — всегда максимум одна попытка
            if (this.attemptCount >= 1) {
                isAttemptsExhausted = true;
            }
        }

        if (isAttemptsExhausted) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_NO_MORE_ATTEMPTS') });
            return;
        }
        
        // Если ответ уже правильный, блокируем кнопку для всех типов вопросов
        if (this.isAnswerCorrect) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_NO_MORE_ATTEMPTS') });
            return;
        }
        
        let answer = this.getCurrentAnswer();

        // Валидация: проверка наличия ответа
        if ((questionType === 'SINGLE' || questionType === 'MULTI') && (!answer || (Array.isArray(answer) && answer.length === 0))) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_SELECT_ANSWER_OPTION') });
            return;
        } else if (questionType === 'FREE' && (!answer || !answer.trim())) {
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ENTER_ANSWER') });
            return;
        }
        
        // Устанавливаем флаг загрузки и обновляем состояние кнопок
        this.isLoading = true;
        this.updateControlsState();

        // Сохраняем ссылку на this для использования в callback-функциях
        const self = this;
        
        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'checkInstant', {
            mode: 'class',
            data: {
                attemptId: this.attemptId,
                questionId: this.currentQuestion.ID,
                answer: answer
            }
        }).then(function(response) {
            // Сбрасываем флаг загрузки
            self.isLoading = false;
            
            if (response.status === 'success') {
                // Получаем данные из ответа сервера
                const attemptsCount = response.data.attempts_count || 0;
                const isCorrect = response.data.is_correct;
                
                // Обновляем состояние на основе ответа
                self.isAnswerCorrect = isCorrect;
                self.attemptCount = attemptsCount;
                self.isReadOnly = response.data.is_read_only || false;
                
                // Если сервер прислал обновленные статусы всех вопросов - обновляем
                if (response.data.statuses && Array.isArray(response.data.statuses)) {
                    self.questionStatuses = response.data.statuses;
                    
                    // Принудительно обновляем прогресс-бар, чтобы синхронизировать статусы
                    self.loadProgressBar(response.data.statuses);
                }
                
                // Обновляем состояние кнопок и полей ввода ПЕРЕД показом фидбека
                // чтобы кнопка "Следующий вопрос" / "Завершить тест" обновилась сразу
                self.updateControlsState();
                
                self.showInstantFeedback(
                    isCorrect, 
                    response.data.comment, 
                    answer, 
                    response.data.admin_comment,
                    attemptsCount
                );
                
                // Обновляем состояние кнопок еще раз ПОСЛЕ фидбека (на случай изменений в showInstantFeedback)
                self.updateControlsState();
            }
        }, function(response) {
            // Сбрасываем флаг загрузки в случае ошибки
            self.isLoading = false;
            self.updateControlsState();
            BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_CHECK_ANSWER') });
        });
    },

    /**
     * ========== ОТОБРАЖЕНИЕ ОБРАТНОЙ СВЯЗИ ПРИ МГНОВЕННОЙ ПРОВЕРКЕ ==========
     * Показывает результат проверки ответа (правильный/неправильный)
     * 
     * Что делает:
     * - Для правильных ответов: показывает зеленый блок, для FREE вопросов с AI комментариями - ждет нажатия кнопки
     * - Для неправильных ответов: показывает желтый блок с комментарием, увеличивает счетчик попыток
     * - Если превышено количество попыток - автоматически переходит к следующему вопросу
     * - Показывает кнопку "Пропустить вопрос" после исчерпания попыток
     * - Для администраторов: показывает отладочный комментарий AI
     * 
     * Где выводит:
     * - instant-feedback: блок с результатом проверки (зеленый для правильных, желтый для неправильных)
     * - skip-question-btn: кнопка "Пропустить вопрос" (появляется после исчерпания попыток)
     * - skip-warning: предупреждение о пропуске вопроса
     */
    showInstantFeedback: function(isCorrect, comment, lastAnswer, adminDebugComment, attemptsCount) {
        const feedbackDiv = document.getElementById('instant-feedback');
        if (!feedbackDiv) return;

        feedbackDiv.style.display = 'block';
        
        let feedbackHtml = '';
        let isAttemptsExhausted = false; // Объявляем переменную на уровне функции

        // Обработка правильного ответа
        if (isCorrect) {
            feedbackDiv.className = 'alert alert-success mt-3';

            // Для SINGLE/MULTI показываем только текст комментария,
            // чтобы избежать дубля "Верно! Ответ верный!"
            if (this.currentQuestion && (this.currentQuestion.TYPE === 'SINGLE' || this.currentQuestion.TYPE === 'MULTI')) {
                const text = comment && comment.trim() !== '' ? comment : BX.message('SMART_TEST_CORRECT');
                feedbackHtml = BX.util.htmlspecialchars(text);
            }
            else
            {
                // Для FREE вопросов: показываем "Верно!" и комментарий только если он есть
                feedbackHtml = '<strong>' + BX.message('SMART_TEST_CORRECT') + '</strong>';
                if (comment && comment.trim() !== '') {
                    feedbackHtml += ' ' + BX.util.htmlspecialchars(comment);
                }
            }

            this.isAnswerCorrect = true;

            // Скрываем кнопку "Пропустить вопрос" если она была видна
            const skipBtn = document.getElementById('skip-question-btn');
            if (skipBtn) {
                skipBtn.style.display = 'none';
            }
        }
        else
        {
            // Используем attempts_count из параметра (от сервера) или увеличиваем локальный счетчик
            if (attemptsCount !== undefined && attemptsCount !== null) {
                this.attemptCount = attemptsCount;
            }
            else
            {
                this.attemptCount++;
            }
            
            feedbackDiv.className = 'alert alert-warning mt-3';

            // Для SINGLE/MULTI показываем только короткое сообщение "Ответ неверный"
            if (this.currentQuestion.TYPE === 'SINGLE' || this.currentQuestion.TYPE === 'MULTI') {
                feedbackHtml = '<strong>' + BX.message('SMART_TEST_INCORRECT_SHORT') + '</strong>';
            }
            else
            {
                feedbackHtml = '<strong>' + BX.message('SMART_TEST_INCORRECT') + '</strong> ';

                // Для FREE (и админов) добавляем комментарий AI, если он есть
                if ((this.currentQuestion.TYPE === 'FREE' && this.showAiComments === 'Y' && comment && comment.trim() !== '') || (SmartTest.isAdmin && comment && comment.trim() !== '')) {
                    feedbackHtml += BX.util.htmlspecialchars(comment) + ' ';
                }
            }
            
            // Проверяем, исчерпаны ли попытки
            isAttemptsExhausted = false;

            if (this.currentQuestion.TYPE === 'FREE') {
                if (this.allowedIncorrectAttempts >= 0 && this.attemptCount > this.allowedIncorrectAttempts) {
                    isAttemptsExhausted = true;
                }
            } else if (this.currentQuestion.TYPE === 'SINGLE' || this.currentQuestion.TYPE === 'MULTI') {
                if (this.attemptCount >= 1) {
                    isAttemptsExhausted = true;
                }
            }

            if (isAttemptsExhausted) {
                // Попытки исчерпаны - показываем сообщение, но НЕ переходим автоматически
                feedbackHtml += '<div class="mt-2">' + BX.message('SMART_TEST_NO_MORE_ATTEMPTS') + '</div>';
            }
        }

        // Обновляем информацию о количестве попыток
        this.renderAttemptsInfo();
        
        // Обновляем состояние кнопок и полей ввода после изменения состояния
        this.updateControlsState();

        // Add debug comment for admins - moved outside of if/else
        if (SmartTest.isAdmin && adminDebugComment && adminDebugComment.trim() !== '') {
            feedbackHtml += `<details class="mb-3"><summary class="h6 cursor-pointer" style="color: #333;">⚙️ ` + BX.message('SMART_TEST_ADMIN_DEBUG_COMMENT') + `</summary>`;
            feedbackHtml += `<div class="alert alert-secondary mb-0" style="font-size: 14px; border-left: 5px solid #6f42c1; background-color: #e6e6fa; color: #383d41; margin-top: 5px; white-space: pre-wrap; text-align: left; display: block;">`;
            feedbackHtml += BX.util.htmlspecialchars(adminDebugComment.trim());
            feedbackHtml += `</div></details>`;
        }
        
        // Добавляем "Попробуйте еще раз." только для неправильных ответов, если нет других комментариев
        // Для правильных ответов типа SINGLE/MULTI это не нужно
        if (!isCorrect && (!comment || comment.trim() === '')) {
            feedbackHtml += '<small>' + BX.message('SMART_TEST_TRY_AGAIN') + '</small>';
        }
        
        feedbackDiv.innerHTML = feedbackHtml;
        
        // Сбрасываем isAnswerCorrect только для неправильных ответов
        if (!isCorrect) {
            this.isAnswerCorrect = false;
        }
    },

    /**
     * ========== ОТОБРАЖЕНИЕ ИНФОРМАЦИИ О КОЛИЧЕСТВЕ ПОПЫТОК ==========
     * Показывает блок "Попыток осталось: X из Y" внизу, слева от кнопки "Завершить тест досрочно"
     */
    renderAttemptsInfo: function() {
        const node = document.getElementById('attempts-info');
        if (!node || !this.currentQuestion) {
            return;
        }

        let total = null;
        const used = this.attemptCount || 0;
        const type = this.currentQuestion.TYPE;

        if (type === 'FREE') {
            if (this.allowedIncorrectAttempts < 0) {
                // Без ограничений (опция будет реализована позже)
                node.textContent = BX.message('SMART_TEST_ATTEMPTS_UNLIMITED');
                return;
            }
            // ALLOWED_INCORRECT_ATTEMPTS считается как количество допустимых НЕправильных попыток.
            // Всего попыток = неправильные + последняя (потенциально правильная).
            total = this.allowedIncorrectAttempts + 1;
        } else if (type === 'SINGLE' || type === 'MULTI') {
            // Для SINGLE/MULTI всегда максимум одна попытка
            total = 1;
        }
        else
        {
            node.textContent = '';
            return;
        }

        if (total === null) {
            node.textContent = '';
            return;
        }

        const left = Math.max(total - used, 0);
        let template = BX.message('SMART_TEST_ATTEMPTS_INFO') || 'Попыток осталось: #CURRENT# из #TOTAL#';
        node.textContent = template
            .replace('#CURRENT#', left)
            .replace('#TOTAL#', total);
    },

    /**
     * ========== ПЕРЕХОД К СЛЕДУЮЩЕМУ ВОПРОСУ ==========
     * УСТАРЕВШИЙ МЕТОД - использует moveToNextAvailableQuestion() для единообразия
     * 
     * Этот метод оставлен для обратной совместимости (например, старые обработчики в template.php).
     * Все новые вызовы должны использовать moveToNextAvailableQuestion() напрямую.
     * 
     * Параметры игнорируются - используется единый механизм через switchToQuestion
     * 
     * @deprecated Используйте moveToNextAvailableQuestion() вместо этого метода
     */
    moveToNextQuestion: function(skipQuestion, lastAnswer) {
        // Используем единый механизм для всех переходов
        this.moveToNextAvailableQuestion();
    },

    /**
     * ========== ПРОВЕРКА НАЛИЧИЯ ДОСТУПНЫХ ВОПРОСОВ ==========
     * Проверяет, есть ли еще вопросы, на которые можно ответить (can_answer = true)
     * Исключает текущий вопрос, если он уже отвечен или попытки исчерпаны
     * 
     * @returns {boolean} true если есть доступные вопросы, false если все вопросы отвечены
     */
    hasAvailableQuestions: function() {
        if (!this.questionStatuses || this.questionStatuses.length === 0) {
            return false;
        }

        const currentQuestionId = this.currentQuestion ? Number(this.currentQuestion.ID) : null;
        let isCurrentQuestionExhausted = false;

        // Проверяем, исчерпаны ли попытки на текущем вопросе
        if (currentQuestionId) {
            const questionType = this.currentQuestion.TYPE;
            if (questionType === 'FREE') {
                if (this.allowedIncorrectAttempts >= 0 && this.attemptCount > this.allowedIncorrectAttempts) {
                    isCurrentQuestionExhausted = true;
                }
            } else if (questionType === 'SINGLE' || questionType === 'MULTI') {
                if (this.attemptCount >= 1) {
                    isCurrentQuestionExhausted = true;
                }
            }
        }

        // Проверяем, есть ли хотя бы один вопрос с can_answer = true
        // Исключаем текущий вопрос, если он уже отвечен (isAnswerCorrect) или попытки исчерпаны
        for (let i = 0; i < this.questionStatuses.length; i++) {
            const status = this.questionStatuses[i];
            if (status.can_answer) {
                // Если это текущий вопрос и он уже отвечен/исчерпаны попытки - пропускаем
                if (currentQuestionId && Number(status.question_id) === currentQuestionId) {
                    if (this.isAnswerCorrect || isCurrentQuestionExhausted || this.isReadOnly) {
                        continue; // Пропускаем текущий вопрос, ищем следующий
                    }
                }
                return true; // Найден доступный вопрос
            }
        }

        return false;
    },

    /**
     * ========== ПОДСЧЕТ КОЛИЧЕСТВА ДОСТУПНЫХ ВОПРОСОВ ==========
     * Подсчитывает количество доступных вопросов, исключая текущий вопрос
     * (если текущий вопрос еще доступен для ответа)
     * 
     * @returns {number} Количество доступных вопросов (кроме текущего, если он доступен)
     */
    countAvailableQuestions: function() {
        if (!this.questionStatuses || this.questionStatuses.length === 0) {
            return 0;
        }

        const currentQuestionId = this.currentQuestion ? Number(this.currentQuestion.ID) : null;
        let isCurrentQuestionExhausted = false;
        let isCurrentQuestionCorrect = false;

        // Проверяем состояние текущего вопроса
        if (currentQuestionId) {
            const questionType = this.currentQuestion.TYPE;
            isCurrentQuestionCorrect = this.isAnswerCorrect || false;
            
            // Проверяем, исчерпаны ли попытки на текущем вопросе
            if (questionType === 'FREE') {
                if (this.allowedIncorrectAttempts >= 0 && this.attemptCount > this.allowedIncorrectAttempts) {
                    isCurrentQuestionExhausted = true;
                }
            } else if (questionType === 'SINGLE' || questionType === 'MULTI') {
                if (this.attemptCount >= 1) {
                    isCurrentQuestionExhausted = true;
                }
            }
        }

        let count = 0;
        
        // Подсчитываем доступные вопросы, исключая текущий, если он еще доступен
        for (let i = 0; i < this.questionStatuses.length; i++) {
            const status = this.questionStatuses[i];
            if (status.can_answer) {
                // Если это текущий вопрос и он еще доступен для ответа (не отвечен, не исчерпаны попытки, не readonly)
                if (currentQuestionId && Number(status.question_id) === currentQuestionId) {
                    // Текущий вопрос не учитываем в счетчике, если он еще доступен
                    // (так как мы на нем находимся и можем на него ответить)
                    if (!isCurrentQuestionCorrect && !isCurrentQuestionExhausted && !this.isReadOnly) {
                        continue; // Не считаем текущий доступный вопрос
                    }
                }
                count++;
            }
        }

        return count;
    },

    /**
     * ========== ПЕРЕХОД К СЛЕДУЮЩЕМУ ДОСТУПНОМУ ВОПРОСУ ==========
     * Находит следующий доступный вопрос из прогресс-бара и переключается на него
     * Используется для уже отвеченных вопросов (не изменяет текущий вопрос)
     * 
     * Использует тот же механизм, что и прогресс-бар: находит ID следующего вопроса
     * и вызывает switchToQuestion(nextQuestionId), который сам получит актуальные данные с сервера
     */
    moveToNextAvailableQuestion: function() {
        // Защита от race condition: если идет загрузка, игнорируем клик
        if (this.isLoading) {
            return;
        }

        if (!this.currentQuestion || !this.questionStatuses || this.questionStatuses.length === 0) {
            return;
        }

        // Если нет доступных вопросов, завершаем тест без диалога подтверждения
        if (!this.hasAvailableQuestions()) {
            this.finishTestEarly(false); // false = не показывать диалог подтверждения
            return;
        }

        const currentQuestionId = Number(this.currentQuestion.ID);
        
        // Найти индекс текущего вопроса в массиве статусов
        let currentIndex = -1;
        for (let i = 0; i < this.questionStatuses.length; i++) {
            if (Number(this.questionStatuses[i].question_id) === currentQuestionId) {
                currentIndex = i;
                break;
            }
        }

        // Ищем следующий доступный вопрос (can_answer = true), НЕ включая текущий
        let nextQuestionId = null;
        for (let i = currentIndex + 1; i < this.questionStatuses.length; i++) {
            if (this.questionStatuses[i].can_answer) {
                // Дополнительная проверка: не переключаемся на тот же вопрос
                if (Number(this.questionStatuses[i].question_id) !== currentQuestionId) {
                    nextQuestionId = this.questionStatuses[i].question_id;
                    break;
                }
            }
        }

        // Если не найден после текущего, ищем с начала (но не включаем текущий)
        if (!nextQuestionId) {
            for (let i = 0; i < currentIndex; i++) {
                if (this.questionStatuses[i].can_answer) {
                    // Дополнительная проверка: не переключаемся на тот же вопрос
                    if (Number(this.questionStatuses[i].question_id) !== currentQuestionId) {
                        nextQuestionId = this.questionStatuses[i].question_id;
                        break;
                    }
                }
            }
        }

        if (nextQuestionId) {
            // Переключаемся на найденный вопрос через switchToQuestion
            // Это тот же механизм, что и при клике на прогресс-бар
            // switchToQuestion сам получит актуальные данные с сервера, включая attempts_count
            this.switchToQuestion(nextQuestionId);
        }
        else
        {
            // Если следующий вопрос не найден, проверяем, остался ли только текущий доступный вопрос
            // Если текущий вопрос еще доступен (не отвечен, есть попытки), показываем предупреждение
            const availableCount = this.countAvailableQuestions();
            const currentQuestionAvailable = currentQuestionId && 
                !this.isAnswerCorrect && 
                !this.isReadOnly &&
                this.questionStatuses.some(function(s) {
                    return Number(s.question_id) === currentQuestionId && s.can_answer;
                });

            // Если остался только текущий вопрос (availableCount === 0) и он доступен
            if (availableCount === 0 && currentQuestionAvailable) {
                // Это последний вопрос - показываем предупреждение перед завершением
                const confirmMessage = BX.message('SMART_TEST_CONFIRM_FINISH_LAST_QUESTION') || 'Это последний вопрос. Завершить тест?';
                if (!confirm(confirmMessage)) {
                    return; // Пользователь отменил
                }
            }

            // Завершаем тест (с диалогом для последнего вопроса, без диалога если все отвечены)
            this.finishTestEarly(false);
        }
    },

    /**
     * ========== ОТОБРАЖЕНИЕ РЕЗУЛЬТАТОВ ТЕСТА ==========
     * Главная функция для показа финальных результатов теста
     * 
     * Параметры:
     * - result: объект с результатами (score, max_score, status, details)
     * - wasTimedOut: true если тест завершен по истечении времени
     * 
     * Что делает:
     * - Останавливает таймер и скрывает его
     * - Скрывает экран вопроса, показывает экран результатов
     * - Формирует HTML с результатами:
     *   * Заголовок (пройден/не пройден)
     *   * Общий балл и процент
     *   * Детальный разбор каждого вопроса:
     *     - Текст вопроса
     *     - Статус (ВЕРНО/НЕВЕРНО)
     *     - Ответ пользователя
     *     - Комментарий AI (только для FREE вопросов)
     *     - Отладочный комментарий AI (только для администраторов)
     * 
     * Где выводит:
     * - test-result-screen: весь экран с результатами
     *   * Заголовок с результатом (зеленый/красный alert)
     *   * Общий балл
     *   * Карточки с деталями по каждому вопросу:
     *     - Зеленая карточка для правильных ответов
     *     - Красная карточка для неправильных ответов
     *     - Для FREE: спойлер с ответом пользователя
     *     - Для SINGLE/MULTI: текст выбранного варианта
     *     - Комментарий AI (только для FREE вопросов)
     *     - Отладочный комментарий (только для админов)
     */
    finishInstant: function(result, wasTimedOut = false) {
        this.stopTimer();
        const timerDisplay = document.getElementById('timer-display');
        if (timerDisplay) {
            timerDisplay.style.display = 'none';
        }

        // На экране результатов скрываем блок с информацией о попытках
        const attemptsInfoNode = document.getElementById('attempts-info');
        if (attemptsInfoNode) {
            attemptsInfoNode.style.display = 'none';
        }

        document.getElementById('test-question-screen').style.display = 'none';
        const resultScreen = document.getElementById('test-result-screen');
        resultScreen.style.display = 'block';
        
        const container = resultScreen.querySelector('div');
        
        if (!container) {
            resultScreen.innerHTML = '<div><h3 style="text-align: center;">' + BX.message('SMART_TEST_COMPLETE') + '</h3><p style="text-align: center;">' + BX.message('SMART_TEST_RESULTS_UNAVAILABLE') + '</p><div style="text-align: center;"><a href="/smartperftesting/" class="btn btn-primary">' + BX.message('SMART_TEST_BACK_TO_LIST') + '</a></div></div>';
            return;
        }
        
        // Проверяем наличие result и его структуры
        if (result && typeof result === 'object' && (result.score !== undefined || result.details !== undefined)) {
            let html = '';
            
            // Заголовок о завершении по таймеру (если было)
            if (wasTimedOut) {
                html += `<div class="ui-alert ui-alert-warning ui-alert-icon-warning">
                            <span class="ui-alert-message">
                                ` + BX.message('SMART_TEST_TIMED_OUT') + `
                            </span>
                        </div>`
            }
            
            const score = result.score;
            const maxScore = result.max_score || score;
            const status = result.status;
            const percentage = maxScore > 0 ? Math.round((score / maxScore) * 100) : 0;
            const penaltyPoints = result.penalty_points || 0;

            // Заголовок результата (пройден/не пройден)
            if (status === 'COMPLETED') {
                html += `<div class="ui-alert ui-alert-success">
                            <span class="ui-alert-message">
                                ` + BX.message('SMART_TEST_PASSED_CONGRATS') + `
                            </span>
                        </div>`
            }
            else
            {
                html += `<div class="ui-alert ui-alert-danger ui-alert-icon-danger">
                            <span class="ui-alert-message">
                                ` + BX.message('SMART_TEST_FAILED') + `
                            </span>
                        </div>`
            }
            
            // Общий балл
            html += `<p class="ui-text --lg">` + BX.message('SMART_TEST_YOUR_RESULT') + `: <span class="ui-text --accent">${score} ` + BX.message('SMART_TEST_POINTS_FROM') + ` ${maxScore}</span> (${percentage}%)</p>`;

            // Информация о штрафе, если применялся
            if (penaltyPoints > 0) {
                html += `<p class="ui-text --lg">` + (BX.message('SMART_TEST_PENALTY_POINTS') || 'Вычтено баллов') + `: <span class="ui-text --accent">${penaltyPoints}</span></p>`;
            }
            
            // Детальный разбор каждого вопроса
            if (result.details && result.details.length > 0) {
                html += `<span class="ui-headline --lg">` + BX.message('SMART_TEST_DETAILS_ANALYSIS') + `:</span>`;
                result.details.forEach(function(detail, index) {
                    const isCorrect = detail.is_correct;
                    const statusText = isCorrect ? BX.message('SMART_TEST_CORRECT_CAPS') : BX.message('SMART_TEST_INCORRECT_CAPS');
                    const questionNumber = index + 1
                    let userAnswerBlock = ''
                    switch (detail.question_type)
                    {
                        case 'FREE':
                            if (((detail.user_answer_text || '') + '').trim() !== '')
                            {
                                userAnswerBlock = `<details class="mb-2">
                                        <summary class="cursor-pointer">Ваш ответ</summary>
                                        <div class="alert alert-light mb-0">${BX.util.htmlspecialchars(((detail.user_answer_text || '') + '').trim())}</div>
                                    </details>`
                            }
                            break
                        case 'MULTI':
                            userAnswerBlock = `<details class="mb-2">
                                        <summary class="cursor-pointer">Ваш ответ</summary>
                                        <div class="alert alert-light mb-0">${
                                            BX.util.htmlspecialchars(
                                                ((detail.user_answer_text || '') + '')
                                            ).replace(/\r?\n/g, '<br>')
                                        }</div>
                                    </details>`
                            break
                        default:
                            userAnswerBlock = `
                                            <strong>${BX.message('SMART_TEST_YOUR_ANSWER')}:</strong> 
                                            <span>${
                                                BX.util.htmlspecialchars(
                                                    ((detail.user_answer_text || '') + '')
                                                )
                                            }</span>`
                            break

                    }

                    html += `
                        <div class="ui-alert ui-alert-${isCorrect ? 'success' : 'danger'} answer-result">
                            <div class="ui-alert-message">
                                <span>${BX.message('SMART_TEST_QUESTION') + questionNumber}:</span>
                                <span>${BX.util.htmlspecialchars(detail.question_text)}</span>
                                <strong>${statusText}</strong>
                            </div>
                            <div class="ui-text">
                                ${userAnswerBlock}
                            </div>
                            <div class="ui-text">
                                ${detail.ai_comment && detail.question_type === 'FREE' && SmartTest.showAiCommentsInResults === 'Y' ? `
                                    <details class="mb-2" style="margin-left: 0;">
                                        <summary class="cursor-pointer" style="font-size: 13px; font-weight: 600; color: #333; padding: 4px 0;">Комментарий AI</summary>
                                        <div class="alert alert-info mb-0" style="font-size: 13px; border-left: 3px solid #17a2b8; background-color: #d1ecf1; color: #0c5460; margin-top: 4px; padding: 8px; white-space: pre-wrap; text-align: left;">${BX.util.htmlspecialchars(((detail.ai_comment || '') + '').trim())}</div>
                                    </details>
                                ` : ''}
                            </div>
                            <div class="ui-text">
                                ${SmartTest.isAdmin && detail.admin_ai_comment ? `
                                    <details class="mb-2" style="margin-left: 0;">
                                        <summary class="cursor-pointer" style="font-size: 13px; font-weight: 600; color: #333; padding: 4px 0;">⚙️ ` + BX.message('SMART_TEST_ADMIN_DEBUG_COMMENT') + `</summary>
                                        <div class="alert alert-secondary mb-0" style="font-size: 13px; border-left: 3px solid #6f42c1; background-color: #e6e6fa; color: #383d41; margin-top: 4px; padding: 8px; white-space: pre-wrap; text-align: left; display: block;">${BX.util.htmlspecialchars(detail.admin_ai_comment.trim())}</div>
                                    </details>
                                ` : ''}
                            </div>
                        </div>
                    `;
                });
            } 
            
            const existingHeader = container.querySelector('h3');
            if (existingHeader) existingHeader.style.display = 'none';
            
            const resultDiv = document.createElement('div');
            resultDiv.innerHTML = html;
            container.insertBefore(resultDiv, container.firstChild);
        }
        else
        {
            // Если result не передан или имеет неправильную структуру, показываем сообщение
            const existingHeader = container.querySelector('h3');
            const existingParagraph = container.querySelector('p');
            if (existingHeader) existingHeader.style.display = 'none';
            if (existingParagraph) existingParagraph.style.display = 'none';
            
            // Добавляем сообщение о том, что результаты проверяются
            const checkingDiv = document.createElement('div');
            checkingDiv.className = 'alert alert-info';
            checkingDiv.innerHTML = '<h4>' + BX.message('SMART_TEST_COMPLETE') + '</h4><p>Ваши ответы отправлены на проверку. Результаты будут доступны после завершения проверки.</p>';
            container.insertBefore(checkingDiv, container.firstChild);
        }
        
        // Прокрутка вверх страницы для показа результатов с самого начала
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },
    
    /**
     * ========== СОХРАНЕНИЕ ОТВЕТА В РЕЖИМЕ BATCH ==========
     * Сохраняет ответ и переходит к следующему вопросу без проверки
     * (проверка происходит в конце теста)
     * 
     * Что делает:
     * - Валидирует наличие ответа
     * - Отправляет AJAX-запрос на сохранение ответа
     * - Если тест завершен - показывает результаты
     * - Если есть следующий вопрос - показывает его
     * 
     * Где выводит:
     * - test-question-screen: следующий вопрос или скрывается при завершении
     * - test-result-screen: результаты теста (через finishInstant)
     */
    saveAnswerBatch: function() {
        // Защита от race condition: если идет загрузка, игнорируем клик
        if (this.isLoading) {
            return;
        }

        let answer = null;
        const questionType = this.currentQuestion.TYPE;

        // Валидация и извлечение ответа в зависимости от типа вопроса
        if (questionType === 'SINGLE') {
            const selected = document.querySelector('input[name="answer"]:checked');
            if (!selected) {
                BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_SELECT_ANSWER_OPTION') });
                return;
            }
            answer = selected.value;
        } else if (questionType === 'MULTI') {
            const selectedOptions = Array.from(document.querySelectorAll('input[name="answer[]"]:checked'))
                                        .map(checkbox => checkbox.value);
            if (selectedOptions.length === 0) {
                BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_SELECT_AT_LEAST_ONE_OPTION') });
                return;
            }
            answer = selectedOptions;
        } else if (questionType === 'FREE') {
            const text = document.getElementById('free_answer').value;
            if (!text.trim()) {
                BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ENTER_ANSWER') });
                return;
            }
            answer = text;
        }

        // Блокируем кнопку "Проверить ответ" для режима instant
        if (this.checkMode === 'instant') 
        {
            const checkBtn = document.getElementById('check-answer-btn');
            if (checkBtn) {
                checkBtn.disabled = true;
                checkBtn.classList.add('--disabled');
                const checkBtnTextInner = checkBtn.querySelector('.ui-btn-text-inner');
                if (checkBtnTextInner) {
                    checkBtnTextInner.textContent = BX.message('SMART_TEST_LOADING');
                }
            }
        }

        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'saveAnswer', {
            mode: 'class',
            data: {
                attemptId: this.attemptId,
                questionId: this.currentQuestion.ID,
                answer: answer
            }
        }).then(function(response) {
             if (btn) {
                 btn.disabled = false;
                 btn.innerText = BX.message('SMART_TEST_NEXT');
             }

             if (response.status === 'success') {
                 if (response.data.is_finished) {
                     SmartTest.finishInstant(response.data.result || null, response.data.was_timed_out || false);
                 }
                else
                {
                     SmartTest.renderQuestion(response.data.next_question);
                 }
             }
        }, function(response) {
             if (btn) {
                 btn.disabled = false;
                 btn.innerText = BX.message('SMART_TEST_NEXT');
             }
             BX.UI.Notification.Center.notify({ content: BX.message('SMART_TEST_ERROR_SAVE_ANSWER') });
        });
    },

    /**
     * ========== ФУНКЦИЯ finish (УСТАРЕВШАЯ) ==========
     * Эта функция не используется в текущей версии
     * Вместо неё используется finishInstant()
     * Оставлена для обратной совместимости
     */
    finish: function(result, wasTimedOut = false) {
        this.stopTimer();
        const timerDisplay = document.getElementById('timer-display');
        if (timerDisplay) {
            timerDisplay.style.display = 'none';
        }

        document.getElementById('test-question-screen').style.display = 'none';
        const resultScreen = document.getElementById('test-result-screen');
        resultScreen.style.display = 'block';

        if (result) {
            let html = '';
            if (wasTimedOut) {
                html += `<div class="alert alert-info"><h4>` + BX.message('SMART_TEST_TIMED_OUT') + `</h4></div>`;
            }
            const score = result.score;
            const maxScore = result.max_score || score;
            const status = result.status;
            const percentage = maxScore > 0 ? Math.round((score / maxScore) * 100) : 0;

            if (status === 'COMPLETED') {
                html += `<div class="alert alert-success"><h4><i class="fa fa-check-circle"></i> ` + BX.message('SMART_TEST_PASSED_CONGRATS') + `</h4></div>`;
            }
            else
            {
                html += `<div class="alert alert-danger"><h4><i class="fa fa-times-circle"></i> ` + BX.message('SMART_TEST_FAILED') + `</h4></div>`;
            }
            
            html += `<p class="lead mt-3">` + BX.message('SMART_TEST_YOUR_RESULT') + `: <strong>${score} ` + BX.message('SMART_TEST_POINTS_FROM') + ` ${maxScore}</strong> (${percentage}%)</p>`;
            
            if (result.details && result.details.length > 0) {
                html += `<h5 class="mt-4 mb-3">` + BX.message('SMART_TEST_DETAILS_ANALYSIS') + `:</h5>`;
                result.details.forEach(function(item, index) {
                    const isCorrect = item.is_correct;
                    const borderColor = isCorrect ? '#198754' : '#c82333';
                    const bgColor = isCorrect ? '#c3e6cb' : '#f5c6cb';
                    const textColor = isCorrect ? '#155724' : '#721c24';
                    const statusText = isCorrect ? BX.message('SMART_TEST_CORRECT_CAPS') : BX.message('SMART_TEST_INCORRECT_CAPS');
                    const icon = isCorrect ? '✅' : '❌';
                    
                    html += `
                        <div class="card" style="border: 2px solid ${borderColor}; background-color: ${bgColor}; margin-bottom: 6px;">
                            <div class="card-body" style="padding: 10px 12px 10px 10px;">
                                <div class="d-flex justify-content-between align-items-start mb-2" style="padding-left: 0;">
                                    <h6 class="mb-0" style="flex: 1; font-size: 14px; color: #333; display: flex;">
                                        <span style="min-width: 110px; flex-shrink: 0;">${icon} <strong>` + BX.message('SMART_TEST_QUESTION') + ` ${index + 1}:</strong></span>
                                        <span style="text-align: left;">${BX.util.htmlspecialchars(item.question)}</span>
                                    </h6>
                                    <span style="background-color: ${borderColor}; color: white; padding: 4px 10px; border-radius: 4px; font-weight: bold; font-size: 13px; white-space: nowrap; margin-left: 10px;">
                                        ${statusText}
                                    </span>
                                </div>
                                <div style="background-color: white; padding: 8px 10px; border-radius: 4px; border-left: 3px solid ${borderColor}; margin-bottom: 6px; margin-left: 0;">
                                    <p class="mb-0" style="font-size: 13px;">
                                        <strong>` + BX.message('SMART_TEST_YOUR_ANSWER') + `:</strong> 
                                        <span style="color: ${textColor}; font-weight: bold; font-size: 14px;">${BX.util.htmlspecialchars(item.user_answer || BX.message('SMART_TEST_NOT_SPECIFIED'))}</span>
                                    </p>
                                </div>
                                ${item.ai_comment && (item.show_ai_comments_in_results || SmartTest.isAdmin) ? `
                                    <div class="alert alert-info mb-0" style="font-size: 14px; border-left: 5px solid #17a2b8; background-color: #d1ecf1; color: #0c5460;">
                                        <strong>💬 ` + BX.message('SMART_TEST_COMMENT') + `:</strong> ${BX.util.htmlspecialchars(item.ai_comment)}
                                    </div>
                                ` : ''}
                            </div>
                        </div>
                    `;
                });
                html += `</div>`;
            }
            
            const container = resultScreen.querySelector('div');
            
            const existingHeader = container.querySelector('h3');
            if (existingHeader) existingHeader.style.display = 'none';
            
            const resultDiv = document.createElement('div');
            resultDiv.innerHTML = html;
            container.insertBefore(resultDiv, container.firstChild);
        }
        else
        {
            container.innerHTML = '<div class="alert alert-success"><h4>' + BX.message('SMART_TEST_PASSED_CONGRATS') + '</h4></div><p class="lead mt-3">' + BX.message('SMART_TEST_ALL_ANSWERS_CORRECT') + '</p><a href="/smartperftesting/" class="btn btn-outline-primary">' + BX.message('SMART_TEST_BACK_TO_LIST') + '</a>';
        }
        
        // Прокрутка вверх страницы для показа результатов с самого начала
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },
    
    /**
     * ========== ИНИЦИАЛИЗАЦИЯ ПЕРЕКЛЮЧАТЕЛЕЙ КОДА ==========
     * Настраивает кнопки для сворачивания/разворачивания блоков кода в вопросах
     * 
     * Что делает:
     * - Находит все кнопки .code-toggle
     * - Назначает обработчики для сворачивания/разворачивания блоков кода
     * - Подсвечивает синтаксис кода через Prism.js (если подключен)
     * 
     * Где выводит:
     * - .code-content: блоки с кодом в вопросах (скрываются/показываются)
     */
    initCodeToggles: function() {
        const toggleButtons = document.querySelectorAll('.code-toggle');
        toggleButtons.forEach(button => {
            const parent = button.parentElement;
            const codeContent = parent ? parent.querySelector('.code-content') : null;
            const lines = parent ? parent.dataset.lines : null;

            // Разворачиваем блок кода по умолчанию
            if (codeContent) {
                codeContent.style.display = 'block';
            }

            // Находим элемент ui-btn-text-inner для обновления текста
            const textInner = button.querySelector('.ui-btn-text-inner');
            if (!textInner) {
                return; // Если структура не соответствует ожидаемой, пропускаем
            }

            // Обновляем текст под состояние "развернуто"
            textInner.textContent = '▲ ' + BX.message('SMART_TEST_COLLAPSE_CODE');

            button.addEventListener('click', function(e) {
                e.preventDefault();
                const localParent = this.parentElement;
                const localCodeContent = localParent ? localParent.querySelector('.code-content') : null;
                const localLines = localParent ? localParent.dataset.lines : null;
                const localTextInner = this.querySelector('.ui-btn-text-inner');

                if (!localCodeContent || !localTextInner) {
                    return;
                }

                if (localCodeContent.style.display === 'none') {
                    localCodeContent.style.display = 'block';
                    localTextInner.textContent = '▲ ' + BX.message('SMART_TEST_COLLAPSE_CODE');
                }
                else
                {
                    localCodeContent.style.display = 'none';
                    const showText = '▼ ' + BX.message('SMART_TEST_SHOW_CODE') + (localLines ? ' (' + localLines + ' ' + SmartTest.pluralize(localLines) + ')' : '');
                    localTextInner.textContent = showText;
                }
            });
        });

        // Подсветка синтаксиса кода через Prism.js
        if (typeof Prism !== 'undefined') {
            Prism.highlightAll();
        }
    },
    
    /**
     * ========== СКЛОНЕНИЕ СЛОВ (РУССКИЙ ЯЗЫК) ==========
     * Возвращает правильную форму слова "строка" в зависимости от числа
     * 
     * Примеры:
     * - 1 строка
     * - 2 строки
     * - 5 строк
     */
    pluralize: function(number) {
        const cases = [2, 0, 1, 1, 1, 2];
        const titles = [BX.message('SMART_TEST_LINE_1'), BX.message('SMART_TEST_LINE_2'), BX.message('SMART_TEST_LINE_3')];
        return titles[(number % 100 > 4 && number % 100 < 20) ? 2 : cases[Math.min(number % 10, 5)]];
    },

    /**
     * ========== ЗАГРУЗКА И ОТОБРАЖЕНИЕ ПРОГРЕСС-БАРА ==========
     * Загружает статусы всех вопросов и отображает прогресс-бар
     */
    questionIndexMap: {}, // Mapping ID вопроса -> индекс (позиция)
    
    loadProgressBar: function(statuses) {
        if (!Array.isArray(statuses)) {
            return;
        }

        // Сохраняем статусы для последующего использования
        SmartTest.questionStatuses = statuses;

        SmartTest.renderProgressBar(statuses);
    },

    /**
     * ========== ОТРИСОВКА ПРОГРЕСС-БАРА ==========
     * Создает элементы прогресс-бара на основе статусов вопросов
     */
    renderProgressBar: function(statuses) {
        const progressBarContainer = document.getElementById('question-progress-bar');
        if (!progressBarContainer) {
            return;
        }

        progressBarContainer.innerHTML = `<span class="ui-text --lg">Вопросы:</span>`;

        // Адаптивный размер для большого количества вопросов
        // Убираем предыдущие классы компактности
        progressBarContainer.classList.remove('compact', 'very-compact');
        
        if (statuses.length > 40) {
            // Очень компактный размер для 40+ вопросов
            progressBarContainer.classList.add('very-compact');
        } else if (statuses.length > 25) {
            // Компактный размер для 25-40 вопросов
            progressBarContainer.classList.add('compact');
        }

        // Сохраняем mapping ID вопроса -> индекс для нумерации
        SmartTest.questionIndexMap = {};
        
        statuses.forEach(function(status, index) {
            // Сохраняем индекс вопроса
            SmartTest.questionIndexMap[status.question_id] = index + 1;

            const label = new BX.UI.System.Label.Label({
                value: index + 1,
                style: BX.UI.System.Label.LabelStyle.OUTLINE_NO_ACCENT,
            });
            
            // Определяем базовый класс на основе статуса
            let statusClass = status.status.toLowerCase().replace('_', '-');
            
            // Если это текущий выбранный вопрос, всегда делаем его синим (in-progress)
            // независимо от статуса в БД
            // Приводим к числу для корректного сравнения (на случай, если один из них строка)
            let isCurrentQuestion = false;
            if (SmartTest.currentQuestion && SmartTest.currentQuestion.ID !== undefined)
            {
                const currentId = Number(SmartTest.currentQuestion.ID);
                const statusId = Number(status.question_id);
                // Проверяем, что оба значения - валидные числа
                if (!isNaN(currentId) && !isNaN(statusId))
                {
                    isCurrentQuestion = currentId === statusId;
                }
                else
                {
                    // Если не числа, сравниваем как строки
                    isCurrentQuestion = String(SmartTest.currentQuestion.ID) === String(status.question_id);
                }
            }
            
            if (isCurrentQuestion)
            {
                label.setStyle(BX.UI.System.Label.LabelStyle.TINTED)
            }
            else
            {
                switch (statusClass)
                {
                    case 'answered-incorrect':
                        label.setStyle(BX.UI.System.Label.LabelStyle.TINTED_WARNING)
                        break
                    case 'answered-correct':
                        label.setStyle(BX.UI.System.Label.LabelStyle.FILLED_SUCCESS)
                        break
                    case 'skipped':
                        label.setStyle(BX.UI.System.Label.LabelStyle.TINTED_NO_ACCENT)
                        break
                    case 'failed':
                        label.setStyle(BX.UI.System.Label.LabelStyle.FILLED_ALERT)
                        break
                }
            }

            let labelContainer = label.render();
            labelContainer.dataset.questionId = status.question_id;

            // Добавляем обработчик клика только для доступных вопросов
            if (status.can_answer)
            {
                labelContainer.addEventListener('click', function() {
                    SmartTest.switchToQuestion(status.question_id);
                });
            }
            else if (status.can_view)
            {
                // Для просмотра отвеченных вопросов
                labelContainer.addEventListener('click', function() {
                    SmartTest.viewQuestion(status.question_id);
                });
            }

            progressBarContainer.appendChild(labelContainer);
        });

        // Показываем кнопку "Завершить тест досрочно"
        const finishBtn = document.getElementById('finish-test-early-btn');
        if (finishBtn) {
            finishBtn.style.display = 'inline-block';
        }
    },

    /**
     * ========== ПЕРЕКЛЮЧЕНИЕ НА ВОПРОС ==========
     * Переключается на доступный вопрос
     */
    switchToQuestion: function(questionId) {
        if (!this.currentQuestion || this.currentQuestion.ID === questionId) {
            return; // Уже на этом вопросе
        }

        const currentQuestionId = this.currentQuestion ? this.currentQuestion.ID : 0;

        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'skipToQuestion', {
            mode: 'class',
            data: {
                attemptId: this.attemptId,
                currentQuestionId: currentQuestionId,
                newQuestionId: questionId
            }
        }).then(function(response) {
            if (response.status === 'success' && response.data) {
                // Обновляем attemptCount из ответа сервера ПЕРЕД рендерингом вопроса
                SmartTest.attemptCount = response.data.attempts_count || 0;
                
                // Обновляем статусы вопросов ДО рендеринга, чтобы renderQuestion мог восстановить состояние
                if (response.data.statuses && Array.isArray(response.data.statuses)) {
                    SmartTest.questionStatuses = response.data.statuses;
                }
                
                // Обновляем состояние на основе ответа сервера ДО рендеринга
                SmartTest.isReadOnly = response.data.is_read_only || false;
                
                // Рендерим вопрос (внутри renderQuestion вызывается renderAttemptsInfo и updateControlsState)
                // renderQuestion сам восстановит isAnswerCorrect из questionStatuses
                SmartTest.renderQuestion(response.data.question);
                
                // Восстановить последний ответ (если есть)
                if (response.data.last_answer) {
                    SmartTest.restoreLastAnswer(response.data.last_answer);
                }
                
                // Явно обновляем информацию о попытках после восстановления ответа
                // Это важно, так как при возврате к вопросу нужно показать правильное количество оставшихся попыток
                // Вызываем после renderQuestion, чтобы гарантировать, что attemptCount уже обновлен
                SmartTest.renderAttemptsInfo();
                
                // Обновляем состояние кнопок и полей ввода (на случай, если что-то изменилось после восстановления ответа)
                SmartTest.updateControlsState();
                
                // Обновить прогресс-бар по данным из ответа
                SmartTest.loadProgressBar(response.data.statuses);
                
                // Прокрутка вверх страницы для показа нового вопроса с самого начала
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ 
                content: BX.message('SMART_TEST_ERROR_SWITCH_QUESTION') || 'Ошибка при переключении вопроса' 
            });
        });
    },

    /**
     * ========== ПРОСМОТР ОТВЕЧЕННОГО ВОПРОСА ==========
     * Открывает вопрос только для просмотра (без возможности редактирования)
     */
    viewQuestion: function(questionId) {
        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'openQuestion', {
            mode: 'class',
            data: {
                attemptId: this.attemptId,
                questionId: questionId
            }
        }).then(function(response) {
            if (response.status === 'success' && response.data) {
                SmartTest.attemptCount = response.data.attempts_count || 0;
                
                // Обновляем статусы вопросов ДО рендеринга, чтобы renderQuestion мог восстановить состояние
                if (response.data.statuses && Array.isArray(response.data.statuses)) {
                    SmartTest.questionStatuses = response.data.statuses;
                }
                
                // Обновляем состояние на основе ответа сервера ДО рендеринга
                SmartTest.isReadOnly = response.data.is_read_only || false;
                
                // Рендерим вопрос (внутри renderQuestion вызывается renderAttemptsInfo и updateControlsState)
                // renderQuestion сам восстановит isAnswerCorrect из questionStatuses
                SmartTest.renderQuestion(response.data.question);
                
                // Восстановить последний ответ (если есть)
                // Используем setTimeout для гарантии, что textarea создан и добавлен в DOM
                if (response.data.last_answer) {
                    setTimeout(function() {
                        SmartTest.restoreLastAnswer(response.data.last_answer);
                        
                        // Явно обновляем информацию о попытках после восстановления ответа
                        // Это важно, так как при возврате к вопросу нужно показать правильное количество оставшихся попыток
                        SmartTest.renderAttemptsInfo();
                        
                        // Обновляем состояние кнопок и полей ввода после восстановления ответа
                        SmartTest.updateControlsState();
                    }, 10); // Небольшая задержка для гарантии, что DOM обновлен
                }
                else
                {
                    // Явно обновляем информацию о попытках
                    SmartTest.renderAttemptsInfo();
                    
                    // Обновляем состояние кнопок и полей ввода
                    SmartTest.updateControlsState();
                }
                
                // Показать краткое сообщение о результате ответа (верно / неверно),
                // если бэкенд передал флаг is_correct. Это работает только для
                // уже проверенных вопросов и не требует дополнительных запросов.
                if (SmartTest.isReadOnly && (response.data.is_correct === 'Y' || response.data.is_correct === 'N')) {
                    SmartTest.showReadonlyFeedback(response.data.is_correct === 'Y');
                }
                
                // Обновить прогресс-бар по данным из ответа (если есть)
                if (response.data.statuses) {
                    SmartTest.loadProgressBar(response.data.statuses);
                }
                
                // Прокрутка вверх страницы для показа вопроса с самого начала
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ 
                content: BX.message('SMART_TEST_ERROR_VIEW_QUESTION') || 'Ошибка при открытии вопроса' 
            });
        });
    },

    /**
     * ========== ОБРАТНАЯ СВЯЗЬ ДЛЯ ПРОСМОТРА ОТВЕЧЕННОГО ВОПРОСА ==========
     * Показывает компактное сообщение "Ответ верный" / "Ответ неверный" при просмотре
     * уже отвеченного вопроса через прогресс-бар, без повторной проверки на сервере.
     */
    showReadonlyFeedback: function(isCorrect) {
        const feedbackDiv = document.getElementById('instant-feedback');
        if (!feedbackDiv) {
            return;
        }

        feedbackDiv.style.display = 'block';

        if (isCorrect) {
            feedbackDiv.className = 'alert alert-success mt-3';
            feedbackDiv.innerHTML = BX.util.htmlspecialchars(BX.message('SMART_TEST_CORRECT'));
        }
        else
        {
            feedbackDiv.className = 'alert alert-warning mt-3';
            // Для неверных ответов (статус FAILED) показываем дополнительное сообщение
            let feedbackHtml = '<strong>' + BX.util.htmlspecialchars(BX.message('SMART_TEST_INCORRECT_SHORT')) + '</strong>';
            feedbackHtml += '<div class="mt-2">' + BX.message('SMART_TEST_NO_MORE_ATTEMPTS') + '</div>';
            feedbackDiv.innerHTML = feedbackHtml;
        }
    },

    /**
     * ========== ВОССТАНОВЛЕНИЕ ПОСЛЕДНЕГО ОТВЕТА ==========
     * Восстанавливает последний ответ пользователя в форму
     */
    restoreLastAnswer: function(lastAnswer) {
        if (!lastAnswer || !this.currentQuestion) {
            return;
        }

        if (this.currentQuestion.TYPE === 'SINGLE' && lastAnswer.option_id) {
            const radio = document.getElementById('opt_' + lastAnswer.option_id);
            if (radio) {
                radio.checked = true;
            }
        } else if (this.currentQuestion.TYPE === 'MULTI' && lastAnswer.user_text) {
            try {
                const optionIds = JSON.parse(lastAnswer.user_text);
                optionIds.forEach(function(optionId) {
                    const checkbox = document.getElementById('opt_' + optionId);
                    if (checkbox) {
                        checkbox.checked = true;
                    }
                });
            } catch (e) {
                // Ошибка парсинга ответа - игнорируем
            }
        } else if (this.currentQuestion.TYPE === 'FREE') {
            const textarea = document.getElementById('free_answer');
            if (textarea && lastAnswer) {
                // Устанавливаем значение даже если textarea disabled
                // Важно: устанавливаем value ДО блокировки, чтобы значение отобразилось
                // Проверяем user_text, но также проверяем, что он не пустой
                const savedValue = lastAnswer.user_text ? String(lastAnswer.user_text).trim() : '';
                if (savedValue) {
                    textarea.value = savedValue;

                    // Обновляем высоту textarea под уже сохраненный ответ
                    // Нужно сбросить высоту перед вычислением новой
                    textarea.style.height = 'auto';
                    textarea.style.height = textarea.scrollHeight + 'px';
                }
            }
        }
    },

    /**
     * ========== АВТОРАСШИРЯЕМОЕ ПОЛЕ ВВОДА ДЛЯ СВОБОДНОГО ОТВЕТА ==========
     * Инициализирует автоизменение высоты textarea по мере ввода текста
     * 
     * Что делает:
     * - Устанавливает начальную высоту на основе содержимого
     * - На каждое событие input пересчитывает высоту по scrollHeight
     * - Не задает максимальную высоту: поле растет вместе с текстом
     */
    initAutoGrowingTextarea: function(textarea) {
        if (!textarea) {
            return;
        }

        textarea.style.overflowY = 'hidden';

        const resize = function() {
            textarea.style.height = 'auto';
            textarea.style.height = textarea.scrollHeight + 'px';
        };

        textarea.addEventListener('input', resize);

        // Устанавливаем корректную высоту для начального состояния
        resize();
    },

    /**
     * ========== ЗАВЕРШЕНИЕ ТЕСТА ДОСРОЧНО ==========
     * Завершает тест досрочно, помечая неотвеченные вопросы как неверные
     * 
     * @param {boolean} showConfirm - показывать ли диалог подтверждения (по умолчанию true)
     */
    finishTestEarly: function(showConfirm) {
        // По умолчанию показываем диалог подтверждения
        if (showConfirm === undefined) {
            showConfirm = true;
        }

        // Если нужно показать диалог подтверждения, проверяем подтверждение пользователя
        if (showConfirm) {
            if (!confirm(BX.message('SMART_TEST_CONFIRM_FINISH_EARLY') || 'Вы уверены, что хотите завершить тест досрочно? Неотвеченные вопросы будут засчитаны как неверные.')) {
                return;
            }
        }

        BX.ajax.runComponentAction('smartperftesting:testing.pass', 'finishTestEarly', {
            mode: 'class',
            data: {
                attemptId: this.attemptId
            }
        }).then(function(response) {
            if (response.status === 'success' && response.data) {
                if (response.data.is_finished && response.data.result) {
                    SmartTest.finishInstant(response.data.result, false);
                }
            }
        }, function(response) {
            BX.UI.Notification.Center.notify({ 
                content: BX.message('SMART_TEST_ERROR_FINISH_EARLY') || 'Ошибка при завершении теста' 
            });
        });
    }
};

/**
 * ====================================================================
 * ИНИЦИАЛИЗАЦИЯ ПРИ ЗАГРУЗКЕ СТРАНИЦЫ
 * ====================================================================
 * 
 * Вызывается после полной загрузки DOM
 * Инициализирует компонент только если не находимся в режиме результатов
 * (режим результатов используется для показа истории попыток)
 */
BX.ready(function() {
    // Проверяем, что компонент не находится в режиме результатов перед инициализацией SmartTest
    const smartTestApp = document.getElementById('smart-test-app');
    if (smartTestApp && smartTestApp.dataset.isResultsMode !== 'Y') {
        SmartTest.init();
    }
});
