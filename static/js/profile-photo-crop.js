(() => {
    'use strict';

    const form = document.getElementById('formEditarPerfil');
    const picker = document.getElementById('editFoto');
    const editor = document.getElementById('profilePhotoCrop');
    const canvas = document.getElementById('profileCropPreview');
    const context = canvas?.getContext('2d');
    if (!form || !picker || !editor || !context || !canvas.toBlob || !form.requestSubmit) return;

    const zoom = document.getElementById('profileCropZoom');
    const horizontal = document.getElementById('profileCropX');
    const vertical = document.getElementById('profileCropY');
    const status = document.getElementById('profileCropStatus');
    const side = canvas.width;
    let image = null;
    let loadedFile = null;
    let crop = null;
    let drag = null;
    let loading = false;
    let saving = false;
    let revision = 0;

    function announce(message) {
        status.hidden = !message;
        status.textContent = message;
    }

    function limits() {
        const scale = side / Math.min(image.naturalWidth, image.naturalHeight) * Number(zoom.value) / 100;
        const width = image.naturalWidth * scale;
        const height = image.naturalHeight * scale;
        return {width, height, dx: Math.max(0, width - side), dy: Math.max(0, height - side)};
    }

    function render() {
        if (!image) return;
        const {width, height, dx, dy} = limits();
        horizontal.disabled = dx < .01;
        vertical.disabled = dy < .01;
        context.clearRect(0, 0, side, side);
        context.drawImage(image, -dx * Number(horizontal.value) / 100, -dy * Number(vertical.value) / 100, width, height);
    }

    function resetFrame() {
        zoom.value = 100;
        horizontal.value = 50;
        vertical.value = 50;
        render();
    }

    picker.addEventListener('change', async () => {
        const selection = ++revision;
        const file = picker.files?.[0];
        loading = false;
        crop = null;
        image = null;
        loadedFile = null;
        editor.hidden = true;
        announce('');
        if (!file) return;
        if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size > 5 * 1024 * 1024) {
            picker.value = '';
            announce('Escolha uma foto JPG, PNG ou WebP de até 5 MB.');
            return;
        }

        loading = true;
        announce('Carregando a prévia da foto…');
        const url = URL.createObjectURL(file);
        const candidate = new Image();
        try {
            await new Promise((resolve, reject) => {
                candidate.onload = resolve;
                candidate.onerror = reject;
                candidate.src = url;
            });
            if (selection !== revision) return;
            image = candidate;
            loadedFile = file;
            editor.hidden = false;
            resetFrame();
            announce('Prévia pronta. Ajuste a posição e salve as alterações.');
        } catch {
            if (selection !== revision) return;
            picker.value = '';
            announce('Não foi possível abrir esta imagem. Escolha outro arquivo.');
        } finally {
            URL.revokeObjectURL(url);
            if (selection === revision) loading = false;
        }
    });

    [zoom, horizontal, vertical].forEach(control => control.addEventListener('input', render));
    document.getElementById('resetProfileCrop').addEventListener('click', resetFrame);
    document.getElementById('clearProfileCrop').addEventListener('click', () => {
        picker.value = '';
        picker.dispatchEvent(new Event('change'));
        picker.focus();
    });

    canvas.addEventListener('pointerdown', event => {
        if (!image || !event.isPrimary || event.button !== 0) return;
        canvas.setPointerCapture(event.pointerId);
        drag = {id: event.pointerId, x: event.clientX, y: event.clientY,
            horizontal: Number(horizontal.value), vertical: Number(vertical.value)};
        canvas.classList.add('is-dragging');
    });

    const clamp = value => Math.min(100, Math.max(0, value));
    canvas.addEventListener('pointermove', event => {
        if (!image || drag?.id !== event.pointerId) return;
        const {dx, dy} = limits();
        const ratio = side / canvas.getBoundingClientRect().width;
        if (dx >= .01) horizontal.value = clamp(drag.horizontal - (event.clientX - drag.x) * ratio * 100 / dx);
        if (dy >= .01) vertical.value = clamp(drag.vertical - (event.clientY - drag.y) * ratio * 100 / dy);
        render();
    });

    canvas.addEventListener('lostpointercapture', () => {
        drag = null;
        canvas.classList.remove('is-dragging');
    });

    // A imagem quadrada é enviada pelo formulário existente e passa pela validação do servidor.
    // Como a posição está na própria imagem, ela vale em todo lugar que exibe o avatar.
    form.addEventListener('formdata', event => {
        if (crop) event.formData.set(picker.name, crop, 'foto-perfil.png');
    });

    form.addEventListener('submit', event => {
        if (crop || !picker.files?.length) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (saving || loading || !image || picker.files[0] !== loadedFile) return;

        const selection = revision;
        const submitter = event.submitter;
        saving = true;
        announce('Preparando o recorte…');
        render();
        canvas.toBlob(blob => {
            saving = false;
            if (selection !== revision) return;
            if (!blob) {
                announce('Não foi possível preparar o recorte. Escolha a foto novamente.');
                return;
            }
            crop = blob;
            try {
                form.requestSubmit(submitter || undefined);
            } finally {
                crop = null;
            }
        }, 'image/png');
    }, true);
})();
