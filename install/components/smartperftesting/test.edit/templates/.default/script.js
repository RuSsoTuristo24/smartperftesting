BX.ready(function() {
    const form = document.getElementById('test-form');

    function autoExpandTextarea(textarea) {
        textarea.style.height = 'auto';
        textarea.style.height = textarea.scrollHeight + 'px';
    }

    const descriptionTextarea = document.getElementById('test-description');

    if (descriptionTextarea) {
        autoExpandTextarea(descriptionTextarea);
        descriptionTextarea.addEventListener('input', function() {
            autoExpandTextarea(this);
        });
    }

    if (!form) {
        return;
    }

    form.addEventListener('submit', function(e) {
        e.preventDefault();

        const formData = new FormData(form);
        const testData = {
            ID: formData.get('ID'),
            NAME: formData.get('NAME'),
            DESCRIPTION: formData.get('DESCRIPTION'),
            ACTIVE: formData.get('ACTIVE') === 'Y' ? 'Y' : 'N',
            PASSING_SCORE: formData.get('PASSING_SCORE'),
            DURATION: formData.get('DURATION'),
            ALLOWED_INCORRECT_ATTEMPTS: formData.get('ALLOWED_INCORRECT_ATTEMPTS'),
            ALLOW_OVERDUE_WITH_PENALTY: formData.get('ALLOW_OVERDUE_WITH_PENALTY') === 'Y' ? 'Y' : 'N',
            UNLIMITED_FREE_ATTEMPTS: formData.get('UNLIMITED_FREE_ATTEMPTS') === 'Y' ? 'Y' : 'N',
            MAX_ATTEMPTS: formData.get('MAX_ATTEMPTS'),
            SHOW_AI_COMMENTS: formData.get('SHOW_AI_COMMENTS') === 'Y' ? 'Y' : 'N',
            SHOW_AI_COMMENTS_IN_RESULTS: formData.get('SHOW_AI_COMMENTS_IN_RESULTS') === 'Y' ? 'Y' : 'N',
            SHOW_USER_ANSWERS: formData.get('SHOW_USER_ANSWERS') === 'Y' ? 'Y' : 'N',
            SAVE_ADMIN_AI_COMMENT: formData.get('SAVE_ADMIN_AI_COMMENT') === 'Y' ? 'Y' : 'N',
            QUESTIONS_LIMIT: formData.get('QUESTIONS_LIMIT'),
            RANDOMIZE_QUESTIONS: formData.get('RANDOMIZE_QUESTIONS') === 'Y' ? 'Y' : 'N',
            RANDOMIZE_OPTIONS: formData.get('RANDOMIZE_OPTIONS') === 'Y' ? 'Y' : 'N'
        };

        BX.ajax.runComponentAction('smartperftesting:test.edit', 'save', {
            mode: 'class',
            data: {
                testData: testData
            }
        }).then(function(response) {
            if (response.status === 'success') {
                BX.UI.Notification.Center.notify({
                    content: BX.message('SMART_PERF_TESTING_TEST_EDIT_JS_SAVED')
                        || 'Тест сохранён!'
                });

                setTimeout(function() {
                    if (testData.ID > 0) {
                        window.location.href = '/smartperftesting/';
                    } else {
                        window.location.href = '/smartperftesting/edit/?test_id=' + response.data.test_id;
                    }
                }, 500);
            }
        }, function(response) {
            if (response)
            {
                console.error('Error saving test:', response);
            }
            const errorMsg = response.errors && response.errors[0]
                ? response.errors[0].message
                : (BX.message('SMART_PERF_TESTING_TEST_EDIT_JS_SAVE_ERROR_DEFAULT') || 'Ошибка сохранения теста');

            BX.UI.Notification.Center.notify({ content: errorMsg });
        });
    });
});

const TestEdit = {
    deleteTest: function(testId) {
        const confirmMsg = BX.message('SMART_PERF_TESTING_TEST_EDIT_DELETE_CONFIRM') 
            || 'Вы уверены, что хотите удалить этот тест? Все связанные данные (вопросы, попытки, квоты) будут безвозвратно удалены!';
        
        if (!confirm(confirmMsg)) {
            return;
        }

        BX.ajax.runComponentAction('smartperftesting:test.edit', 'delete', {
            mode: 'class',
            data: {
                testId: testId
            }
        }).then(function(response) {
            if (response.status === 'success') {
                const successMsg = BX.message('SMART_PERF_TESTING_TEST_EDIT_DELETE_SUCCESS')
                    || 'Тест успешно удален';
                
                BX.UI.Notification.Center.notify({
                    content: successMsg,
                    position: 'top-right'
                });

                setTimeout(function() {
                    window.location.href = '/smartperftesting/';
                }, 1000);
            }
        }, function(response) {
            if (response)
            {
                console.error('Error deleting test:', response);
            }
            const errorMsg = response.errors && response.errors[0]
                ? response.errors[0].message
                : (BX.message('SMART_PERF_TESTING_TEST_EDIT_DELETE_ERROR') || 'Ошибка при удалении теста');

            BX.UI.Notification.Center.notify({
                content: errorMsg,
                position: 'top-right'
            });
        });
    }
};
