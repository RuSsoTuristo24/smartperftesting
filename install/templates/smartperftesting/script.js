/**
 * Обновление PHP-сессии для предотвращения истечения при длительной работе
 * Использует универсальный метод heartbeat контроллера Auth
 */

(function() {
	'use strict';

	var heartbeatInterval = null;
	var lastHeartbeatTime = 0;
	var HEARTBEAT_INTERVAL = 10 * 60 * 1000; // 10 минут
	var MIN_HEARTBEAT_INTERVAL = 5 * 60 * 1000; // Минимум 5 минут между вызовами

	function sendHeartbeat() {
		if (typeof BX === 'undefined' || !BX.ajax || !BX.ajax.runAction) {
			return;
		}

		var now = Date.now();
		
		// Защита от слишком частых вызовов
		if (now - lastHeartbeatTime < MIN_HEARTBEAT_INTERVAL) {
			return;
		}

		lastHeartbeatTime = now;

		BX.ajax.runAction('smartperftesting.Auth.heartbeat', {
		}).then(function(response) {
		if (response && response.status === 'session_expired') {
			// Сессия истекла - делаем редирект на главную страницу (где пользователь сможет авторизоваться)
			// Не используем window.location.reload(), так как это может быть бесконечный цикл
			// Просто переходим на главную страницу модуля
			var currentPath = window.location.pathname;
			if (currentPath.indexOf('/smartperftesting/') !== -1) {
				// Если мы уже на страницах модуля, делаем редирект на главную
				window.location.href = '/smartperftesting/';
			}
		}
	}, function(response) {
		// Ошибка сети или сервера - игнорируем, редирект произойдет при следующем действии пользователя
		});
	}

	function initSessionHeartbeat() {
		if (typeof BX === 'undefined' || !BX.ajax || !BX.ajax.runAction) {
			return;
		}

		// Отправляем первый heartbeat сразу при инициализации
		sendHeartbeat();

		// Запускаем интервал для регулярных обновлений
		heartbeatInterval = setInterval(function() {
			// Проверяем, видна ли страница (Page Visibility API)
			if (document.hidden) {
				// Страница не видна - пропускаем этот вызов
				// Браузер может приостановить таймеры, поэтому при возврате фокуса сделаем heartbeat
				return;
			}

			sendHeartbeat();
		}, HEARTBEAT_INTERVAL);

		// Обработка возврата на вкладку (Page Visibility API)
		document.addEventListener('visibilitychange', function() {
			if (!document.hidden) {
				// Страница стала видимой - проверяем, когда был последний heartbeat
				var timeSinceLastHeartbeat = Date.now() - lastHeartbeatTime;
				
				// Если прошло больше половины интервала, делаем heartbeat
				if (timeSinceLastHeartbeat > HEARTBEAT_INTERVAL / 2) {
					sendHeartbeat();
				}
			}
		});

		// Обработка фокуса окна (дополнительная защита)
		window.addEventListener('focus', function() {
			var timeSinceLastHeartbeat = Date.now() - lastHeartbeatTime;
			
			if (timeSinceLastHeartbeat > HEARTBEAT_INTERVAL / 2) {
				sendHeartbeat();
			}
		});

		// Heartbeat перед закрытием страницы (если возможно)
		window.addEventListener('beforeunload', function() {
			// Пытаемся отправить синхронный запрос (работает не во всех браузерах)
			if (navigator.sendBeacon && typeof BX !== 'undefined' && BX.ajax) {
				// sendBeacon не поддерживает BX.ajax, но можно попробовать через fetch
				// Для простоты оставляем как есть - при следующем открытии сессия проверится
			}
		});
	}

	if (typeof BX !== 'undefined' && BX.ready) {
		BX.ready(initSessionHeartbeat);
	}
	else
	{
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', function() {
				setTimeout(initSessionHeartbeat, 100);
			});
		}
		else
		{
			setTimeout(initSessionHeartbeat, 100);
		}
	}
})();

