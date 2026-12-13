document.addEventListener('DOMContentLoaded', () => {
    const typeSelect = document.getElementById('type_probleme');
    const sensitiveNotice = document.getElementById('sensitiveNotice');
    const sensitiveTypes = ['harcelement', 'mauvais_comportements'];

    if (typeSelect && sensitiveNotice) {
        const updateNotice = () => {
            if (sensitiveTypes.includes(typeSelect.value)) {
                sensitiveNotice.classList.remove('d-none');
            } else {
                sensitiveNotice.classList.add('d-none');
            }
        };
        typeSelect.addEventListener('change', updateNotice);
        updateNotice();
    }

    const photoInput = document.getElementById('photo');
    const photoError = document.getElementById('photoClientError');
    const maxBytes = 2 * 1024 * 1024;

    if (photoInput && photoError) {
        photoInput.addEventListener('change', () => {
            photoError.classList.add('d-none');
            photoError.textContent = '';

            const file = photoInput.files && photoInput.files[0];
            if (!file) {
                return;
            }

            if (file.size > maxBytes) {
                photoError.textContent = 'Cette photo dépasse la limite de 2 Mo. Choisissez un fichier plus léger.';
                photoError.classList.remove('d-none');
                photoInput.value = '';
                return;
            }

            const allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (file.type && !allowed.includes(file.type)) {
                photoError.textContent = 'Format non accepté. Utilisez uniquement JPG, PNG ou WEBP.';
                photoError.classList.remove('d-none');
                photoInput.value = '';
            }
        });
    }

    document.querySelectorAll('.progress-bar[data-pct]').forEach((bar) => {
        const pct = parseInt(bar.getAttribute('data-pct') || '0', 10);
        if (!Number.isNaN(pct)) {
            bar.style.width = Math.max(0, Math.min(100, pct)) + '%';
        }
    });
});
