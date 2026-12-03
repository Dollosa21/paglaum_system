(() => {
    const eyeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
    const hiddenIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8"></path><path d="M9.9 5.2A10.5 10.5 0 0 1 12 5c6.4 0 10 7 10 7a14 14 0 0 1-3.1 3.9M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1.1 0 2.1-.2 3-.6"></path></svg>';
    const messages = {
        en: { show: 'Show password', hide: 'Hide password' },
        fil: { show: 'Ipakita ang password', hide: 'Itago ang password' }
    };
    let language = localStorage.getItem('applicantLanguage') === 'fil' ? 'fil' : 'en';

    const updateButton = (button, visible) => {
        const label = messages[language][visible ? 'hide' : 'show'];
        button.setAttribute('aria-label', label);
        button.title = label;
        button.setAttribute('aria-pressed', String(visible));
        button.innerHTML = visible ? hiddenIcon : eyeIcon;
    };

    document.querySelectorAll('input[type="password"]').forEach((input, index) => {
        const wrapper = document.createElement('span');
        wrapper.className = 'password-input-wrap';
        const id = input.id || `password-field-${index + 1}`;
        input.id = id;
        input.classList.add('password-input');
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'password-toggle';
        button.setAttribute('aria-controls', id);
        updateButton(button, false);
        button.addEventListener('click', () => {
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            updateButton(button, visible);
        });
        wrapper.appendChild(button);
    });

    document.querySelectorAll('[data-language-switch]').forEach((select) => {
        select.addEventListener('change', () => {
            language = select.value === 'fil' ? 'fil' : 'en';
            document.querySelectorAll('.password-toggle').forEach((button) => {
                updateButton(button, button.getAttribute('aria-pressed') === 'true');
            });
        });
    });
})();
