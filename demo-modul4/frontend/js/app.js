import './bootstrap';
import '../css/app.css';

const tokenKey = 'flipplay.access_token';
const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL ?? '').replace(/\/+$/, '');
const apiUrl = (path) => `${apiBaseUrl}${path}`;
let currentUser = null;
let updateRoleViews = () => {};
let refreshRoleData = async () => {};
let handleUnauthorized = () => {};
let enforceCreatorStudioGuard = () => {};
let logoutCurrentUser = async () => {};

class ApiError extends Error {
    constructor(payload, status) {
        super(payload?.message || `Permintaan gagal (${status}).`);
        this.name = 'ApiError';
        this.status = status;
        this.errors = payload?.errors && typeof payload.errors === 'object' ? payload.errors : {};
    }
}

async function apiRequest(url, { method = 'GET', body } = {}) {
    const token = sessionStorage.getItem(tokenKey);
    const headers = { Accept: 'application/json' };

    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }

    const options = { method, headers };

    if (body !== undefined) {
        if (body instanceof FormData) {
            options.body = body;
        } else {
            headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
    }

    let response;

    try {
        response = await fetch(apiUrl(url), options);
    } catch {
        throw new ApiError({
            message: 'Tidak dapat terhubung ke API. Periksa alamat server dan konfigurasi CORS.',
        }, 0);
    }

    let payload;

    try {
        payload = await response.json();
    } catch {
        throw new ApiError({ message: 'Server mengirim respons yang tidak valid.' }, response.status);
    }

    if (!response.ok) {
        const error = new ApiError(payload, response.status);

        if (response.status === 401 && token) {
            sessionStorage.removeItem(tokenKey);
            handleUnauthorized(error.message);
        }

        throw error;
    }

    return payload;
}

function resetFormErrors(form) {
    form.querySelectorAll('[data-field-error]').forEach((element) => {
        element.textContent = '';
        element.hidden = true;
    });

    const summary = form.querySelector('[data-form-error], .form-error');

    if (summary) {
        summary.textContent = '';
        summary.hidden = true;
    }
}

function showFormError(form, error) {
    resetFormErrors(form);
    let fieldErrorsShown = false;

    Object.entries(error.errors ?? {}).forEach(([field, messages]) => {
        const element = [...form.querySelectorAll('[data-field-error]')]
            .find((fieldError) => fieldError.dataset.fieldError === field);

        if (element) {
            element.textContent = Array.isArray(messages) ? messages[0] : String(messages);
            element.hidden = false;
            fieldErrorsShown = true;
        }
    });

    const summary = form.querySelector('[data-form-error], .form-error');

    if (summary) {
        summary.textContent = error.message || (fieldErrorsShown ? 'Periksa kembali data yang ditandai.' : 'Permintaan gagal.');
        summary.hidden = false;
    }
}

const grid = document.querySelector('#media-grid');
const statusMessage = document.querySelector('#status-message');
const searchInput = document.querySelector('#media-search');
const filterList = document.querySelector('#type-filters');
const resultCount = document.querySelector('#result-count');
const loginDialog = document.querySelector('#login-dialog');
const loginForm = document.querySelector('#login-form');
const registerDialog = document.querySelector('#register-dialog');
const registerForm = document.querySelector('#register-form');
const loginOpenButton = document.querySelector('#login-open');
const loginCloseButton = document.querySelector('#login-close');
const contactForm = document.querySelector('#contact-form');
const contactFeedback = document.querySelector('#contact-feedback');
const navMenuToggle = document.querySelector('#nav-menu-toggle');
const navLinks = document.querySelector('#nav-links');
const loginSubmitButton = document.querySelector('#login-submit');
const loginError = document.querySelector('#login-error');
const registerSubmitButton = document.querySelector('#register-submit');
const registerCloseButton = document.querySelector('#register-close');
const showRegisterButton = document.querySelector('#show-register');
const showLoginButton = document.querySelector('#show-login');
const accountUser = document.querySelector('#account-user');
const accountGreeting = document.querySelector('#account-greeting');
const logoutButton = document.querySelector('#logout-button');
const authFeedback = document.querySelector('#auth-feedback');
const setAuthFeedback = (message, isError = false) => {
    authFeedback.textContent = message;
    authFeedback.hidden = !message;
    authFeedback.classList.toggle('error', isError);
};

if (contactForm && contactFeedback) {
    contactForm.addEventListener('submit', (event) => {
        event.preventDefault();
        contactFeedback.textContent = 'Formulir sudah lengkap, tetapi pesan belum dikirim.';
    });
}

if (navMenuToggle && navLinks) {
    const closeNavigationMenu = () => {
        navLinks.classList.remove('open');
        navMenuToggle.setAttribute('aria-expanded', 'false');
        navMenuToggle.setAttribute('aria-label', 'Buka menu navigasi');
    };

    navMenuToggle.addEventListener('click', () => {
        const isExpanded = navMenuToggle.getAttribute('aria-expanded') === 'true';
        navMenuToggle.setAttribute('aria-expanded', String(!isExpanded));
        navMenuToggle.setAttribute('aria-label', isExpanded ? 'Buka menu navigasi' : 'Tutup menu navigasi');
        navLinks.classList.toggle('open', !isExpanded);
    });

    navLinks.addEventListener('click', (event) => {
        if (event.target.closest('a')) {
            closeNavigationMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && navMenuToggle.getAttribute('aria-expanded') === 'true') {
            closeNavigationMenu();
            navMenuToggle.focus();
        }
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.nav') && navMenuToggle.getAttribute('aria-expanded') === 'true') {
            closeNavigationMenu();
        }
    });
}

if (
    loginDialog && loginForm && loginOpenButton && loginCloseButton && loginSubmitButton
    && loginError && accountUser && accountGreeting && logoutButton && authFeedback
    && registerDialog && registerForm && registerSubmitButton && registerCloseButton
    && showRegisterButton && showLoginButton
) {
    const setAuthenticatedUser = (user) => {
        currentUser = user;
        loginOpenButton.hidden = Boolean(user);
        accountUser.hidden = !user;

        if (user) {
            accountGreeting.textContent = `Halo, ${user.name}`;
        }

        updateRoleViews(user);
        enforceCreatorStudioGuard();

        if (user && currentUser === user) {
            setAuthFeedback('');
            refreshRoleData(user).catch((error) => {
                console.error('Gagal memuat data akun:', error);
                setAuthFeedback(error.message || 'Gagal memuat data akun.', true);
            });
        }
    };

    logoutCurrentUser = async (accessDeniedMessage = null) => {
        logoutButton.disabled = true;
        const logoutRequest = apiRequest('/api/auth/logout', {
            method: 'POST',
        });
        sessionStorage.removeItem(tokenKey);

        if (window.location.hash === '#creator-studio') {
            window.location.hash = '#jelajahi';
        }

        setAuthenticatedUser(null);

        if (accessDeniedMessage) {
            setAuthFeedback(accessDeniedMessage, true);
            loginError.textContent = accessDeniedMessage;
            loginError.hidden = false;

            if (!loginDialog.open) {
                loginDialog.showModal();
            }
        }

        try {
            const payload = await logoutRequest;

            if (!accessDeniedMessage) {
                setAuthFeedback(payload.message || 'Logout berhasil.');
            }
        } catch (error) {
            console.error('Logout FlipPlay gagal:', error);
            const errorMessage = error.status === 401
                ? 'Sesi sudah berakhir. Kamu sudah keluar.'
                : `${error.message || 'Logout gagal.'} Token lokal tetap dihapus.`;
            const message = accessDeniedMessage
                ? `${accessDeniedMessage} ${errorMessage}`
                : errorMessage;
            setAuthFeedback(message, true);

            if (accessDeniedMessage) {
                loginError.textContent = message;
                loginError.hidden = false;
            }
        } finally {
            logoutButton.disabled = false;
        }
    };

    handleUnauthorized = (message) => {
        setAuthenticatedUser(null);
        const messageText = message || 'Sesi berakhir. Silakan masuk kembali.';
        setAuthFeedback(messageText, true);
        loginError.textContent = messageText;
        loginError.hidden = false;

        if (!loginDialog.open) {
            loginDialog.showModal();
        }
    };

    const restoreSession = async () => {
        const token = sessionStorage.getItem(tokenKey);

        if (!token) {
            return;
        }

        try {
            const payload = await apiRequest('/api/auth/me');

            if (!payload.user?.name) {
                throw new Error('Sesi tidak dapat diperiksa.');
            }

            setAuthenticatedUser(payload.user);
        } catch (error) {
            if (error.status === 401) {
                return;
            }

            console.error('Gagal memeriksa sesi FlipPlay:', error);
            setAuthFeedback(error.message || 'Gagal memeriksa sesi.', true);
        }
    };

    loginOpenButton.addEventListener('click', () => {
        setAuthFeedback('');
        resetFormErrors(loginForm);
        loginDialog.showModal();
    });

    loginCloseButton.addEventListener('click', () => loginDialog.close());
    registerCloseButton.addEventListener('click', () => registerDialog.close());

    showRegisterButton.addEventListener('click', () => {
        resetFormErrors(loginForm);
        loginDialog.close();
        registerDialog.showModal();
    });

    showLoginButton.addEventListener('click', () => {
        resetFormErrors(registerForm);
        registerDialog.close();
        loginDialog.showModal();
    });

    loginDialog.addEventListener('click', (event) => {
        if (event.target === loginDialog) {
            loginDialog.close();
        }
    });

    registerDialog.addEventListener('click', (event) => {
        if (event.target === registerDialog) {
            registerDialog.close();
        }
    });

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        resetFormErrors(loginForm);
        loginSubmitButton.disabled = true;
        loginSubmitButton.textContent = 'Memproses...';

        try {
            const payload = await apiRequest('/api/auth/login', {
                method: 'POST',
                body: {
                    email: loginForm.elements.email.value.trim(),
                    password: loginForm.elements.password.value,
                },
            });

            if (typeof payload.access_token !== 'string' || !payload.user?.name) {
                throw new Error('Respons login dari server tidak valid.');
            }

            sessionStorage.setItem(tokenKey, payload.access_token);
            setAuthenticatedUser(payload.user);
            loginDialog.close();
            loginForm.reset();
            setAuthFeedback('');
        } catch (error) {
            console.error('Login FlipPlay gagal:', error);
            showFormError(loginForm, error);
        } finally {
            loginSubmitButton.disabled = false;
            loginSubmitButton.textContent = 'Masuk';
        }
    });

    registerForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        resetFormErrors(registerForm);
        registerSubmitButton.disabled = true;
        registerSubmitButton.textContent = 'Mendaftarkan...';

        try {
            const payload = await apiRequest('/api/auth/register', {
                method: 'POST',
                body: {
                    name: registerForm.elements.name.value.trim(),
                    email: registerForm.elements.email.value.trim(),
                    password: registerForm.elements.password.value,
                    password_confirmation: registerForm.elements.password_confirmation.value,
                },
            });

            if (typeof payload.access_token !== 'string' || !payload.user?.name) {
                throw new Error('Respons pendaftaran dari server tidak valid.');
            }

            sessionStorage.setItem(tokenKey, payload.access_token);
            setAuthenticatedUser(payload.user);
            registerDialog.close();
            registerForm.reset();
            setAuthFeedback('Pendaftaran berhasil. Kamu sudah masuk sebagai user.');
        } catch (error) {
            console.error('Pendaftaran FlipPlay gagal:', error);
            showFormError(registerForm, error);
        } finally {
            registerSubmitButton.disabled = false;
            registerSubmitButton.textContent = 'Daftar';
        }
    });

    logoutButton.addEventListener('click', () => {
        void logoutCurrentUser();
    });

    restoreSession().finally(() => enforceCreatorStudioGuard());
}

if (grid && statusMessage && searchInput && filterList && resultCount) {
    const adminPanel = document.querySelector('#admin-panel');
    const adminUsersStatus = document.querySelector('#admin-users-status');
    const adminUsersList = document.querySelector('#admin-users-list');
    const selectedUserCollection = document.querySelector('#admin-selected-user-collection');
    const selectedUserTitle = document.querySelector('#admin-selected-user-title');
    const selectedUserStatus = document.querySelector('#admin-selected-user-status');
    const selectedUserGrid = document.querySelector('#admin-selected-user-grid');
    const selectedUserClose = document.querySelector('#admin-selected-user-close');
    const creatorStudioLink = document.querySelector('#creator-studio-link');
    const footerCreatorStudioLink = document.querySelector('#footer-creator-studio-link');
    const creatorStudioSection = document.querySelector('#creator-studio');
    const creatorMediaOpenButton = document.querySelector('#creator-media-open');
    const userCollectionPanel = document.querySelector('#user-collection');
    const userCollectionStatus = document.querySelector('#user-collection-status');
    const userCollectionGrid = document.querySelector('#user-collection-grid');
    const mediaDialog = document.querySelector('#media-dialog');
    const mediaForm = document.querySelector('#media-form');
    const deleteMediaDialog = document.querySelector('#delete-media-dialog');
    const deleteMediaMessage = document.querySelector('#delete-media-message');
    const mediaDialogTitle = document.querySelector('#media-dialog-title');
    const mediaDialogClose = document.querySelector('#media-dialog-close');
    const mediaFormSubmit = document.querySelector('#media-form-submit');
    const mediaSaveLoading = document.querySelector('#media-save-loading');
    const mediaFormError = document.querySelector('#media-form-error');
    const mediaFormHint = document.querySelector('#media-form-hint');
    const mediaImageInput = document.querySelector('#media-image');
    let mediaItems = [];
    let userCollectionItems = [];
    let userCollectionIds = new Set();
    let editingMedia = null;
    let pendingDeleteMedia = null;
    let selectedUserRequestId = 0;
    let mediaLoaded = false;
    let activeType = 'all';
    let activeSearch = '';

    const canManageMedia = () => currentUser?.role === 'admin' || currentUser?.role === 'creator';
    const resolveImageUrl = (imageUrl) => {
        if (!imageUrl) {
            return null;
        }

        try {
            return new URL(imageUrl, apiBaseUrl ? `${apiBaseUrl}/` : window.location.href).href;
        } catch {
            return null;
        }
    };

    const renderMedia = () => {
        if (!mediaLoaded) {
            return;
        }

        const filteredItems = mediaItems.filter((media) => {
            const matchesType = activeType === 'all' || media.type === activeType;
            const matchesSearch = `${media.title} ${media.genre ?? ''}`
                .toLowerCase()
                .includes(activeSearch);

            return matchesType && matchesSearch;
        });

        grid.replaceChildren();
        resultCount.textContent = `${filteredItems.length} judul`;
        statusMessage.hidden = true;
        statusMessage.classList.remove('is-loading');
        statusMessage.removeAttribute('aria-busy');

        if (filteredItems.length === 0) {
            const emptyState = document.createElement('div');
            emptyState.className = 'empty-state';
            emptyState.textContent = 'Belum ada judul yang cocok. Coba kata kunci lain, ya!';
            grid.append(emptyState);
            return;
        }

        filteredItems.forEach((media, index) => {
            const card = document.createElement('article');
            card.className = `media-card poster-tone-${index % 5}`;

            const poster = document.createElement('div');
            poster.className = 'media-poster';

            const imageUrl = resolveImageUrl(media.image_url);

            if (imageUrl) {
                const image = document.createElement('img');
                image.src = imageUrl;
                image.alt = `Poster ${media.title}`;
                image.loading = 'lazy';
                poster.append(image);
            } else {
                const placeholder = document.createElement('div');
                placeholder.className = 'poster-placeholder';
                const initials = document.createElement('span');
                initials.textContent = media.title?.trim().charAt(0).toUpperCase() ?? '?';
                placeholder.append(initials);
                poster.append(placeholder);
            }

            const type = document.createElement('span');
            type.className = 'media-type';
            type.textContent = media.type || 'Media';
            poster.append(type);

            const info = document.createElement('div');
            info.className = 'media-info';

            const year = document.createElement('span');
            year.className = 'media-year';
            year.textContent = media.release_year || 'Tahun tidak diketahui';

            const title = document.createElement('h3');
            title.className = 'media-title';
            title.textContent = media.title || 'Tanpa judul';

            const description = document.createElement('p');
            description.className = 'media-description';
            description.textContent = media.description || 'Belum ada deskripsi untuk judul ini.';

            const meta = document.createElement('div');
            meta.className = 'media-meta';

            const genre = document.createElement('span');
            genre.className = 'media-genre';
            genre.textContent = media.genre || 'Genre belum tersedia';

            const episodes = document.createElement('span');
            episodes.className = 'media-episodes';
            episodes.textContent = media.episodes ? `${media.episodes} episode` : media.type || 'Tontonan';

            meta.append(genre, episodes);
            info.append(year, title, description, meta);

            if (canManageMedia()) {
                const actions = document.createElement('div');
                actions.className = 'media-card-actions';

                const editButton = createMediaAction('Edit', () => openMediaDialog(media));
                const deleteButton = createMediaAction('Hapus', () => deleteMedia(media), true);
                actions.append(editButton, deleteButton);
                info.append(actions);
            } else if (currentUser?.role === 'user') {
                const actions = document.createElement('div');
                actions.className = 'media-card-actions';

                const alreadyCollected = userCollectionIds.has(media.id);
                const collectButton = createMediaAction(
                    alreadyCollected ? 'Sudah di koleksi' : 'Tambah ke koleksi',
                    () => addToUserCollection(media),
                );
                collectButton.disabled = alreadyCollected;
                actions.append(collectButton);
                info.append(actions);
            }

            card.append(poster, info);
            grid.append(card);
        });
    };

    const renderFilters = () => {
        const types = [...new Set(mediaItems.map((media) => media.type).filter(Boolean))];
        filterList.replaceChildren();

        ['all', ...types].forEach((type) => {
            const button = document.createElement('button');
            button.className = `filter-chip${activeType === type ? ' active' : ''}`;
            button.type = 'button';
            button.dataset.type = type;
            button.textContent = type === 'all' ? 'Semua' : type;
            button.addEventListener('click', () => {
                activeType = type;
                renderFilters();
                renderMedia();
            });
            filterList.append(button);
        });
    };

    const loadMedia = async () => {
        statusMessage.hidden = false;
        statusMessage.classList.remove('error');
        statusMessage.classList.add('is-loading');
        statusMessage.setAttribute('aria-busy', 'true');
        statusMessage.textContent = 'Lagi nyiapin koleksi...';
        grid.replaceChildren();

        try {
            const payload = await apiRequest('/api/media');

            if (!Array.isArray(payload.data)) {
                throw new Error('Format data katalog tidak sesuai.');
            }

            mediaItems = payload.data;
            mediaLoaded = true;
            renderFilters();
            renderMedia();
        } catch (error) {
            console.error('Gagal memuat katalog FlipPlay:', error);
            statusMessage.classList.remove('is-loading');
            statusMessage.removeAttribute('aria-busy');
            statusMessage.classList.add('error');
            statusMessage.textContent = 'Koleksi belum bisa dimuat. Pastikan server aktif, lalu coba lagi.';

            const retryButton = document.createElement('button');
            retryButton.className = 'retry-button';
            retryButton.type = 'button';
            retryButton.textContent = 'Coba lagi';
            retryButton.addEventListener('click', loadMedia);
            statusMessage.append(retryButton);
        }
    };

    const setPanelStatus = (element, message, isError = false) => {
        element.textContent = message;
        element.hidden = !message;
        element.classList.toggle('error', isError);
    };

    function createMediaAction(label, action, isDanger = false) {
        const button = document.createElement('button');
        button.className = `media-action-button${isDanger ? ' danger' : ''}`;
        button.type = 'button';
        button.textContent = label;
        button.addEventListener('click', async () => {
            if (button.disabled) {
                return;
            }

            button.disabled = true;

            try {
                await action();
            } finally {
                button.disabled = false;
            }
        });
        return button;
    }

    const renderUserCollection = () => {
        userCollectionGrid.replaceChildren();

        if (userCollectionItems.length === 0) {
            const emptyState = document.createElement('p');
            emptyState.className = 'empty-state';
            emptyState.textContent = 'Koleksi kamu masih kosong. Tambahkan film dari katalog.';
            userCollectionGrid.append(emptyState);
            return;
        }

        userCollectionItems.forEach((media) => {
            const card = document.createElement('article');
            card.className = 'media-card';

            const info = document.createElement('div');
            info.className = 'media-info';

            const title = document.createElement('h3');
            title.className = 'media-title';
            title.textContent = media.title;

            const details = document.createElement('p');
            details.className = 'media-description';
            details.textContent = [media.type, media.release_year, media.genre].filter(Boolean).join(' · ');

            const actions = document.createElement('div');
            actions.className = 'media-card-actions';
            actions.append(createMediaAction('Hapus dari koleksi', () => removeFromUserCollection(media), true));

            info.append(title, details, actions);
            card.append(info);
            userCollectionGrid.append(card);
        });
    };

    const loadUserCollection = async () => {
        if (currentUser?.role !== 'user') {
            return;
        }

        setPanelStatus(userCollectionStatus, 'Memuat koleksi pribadi...');

        try {
            const payload = await apiRequest(`/api/users/${currentUser.id}/collections`);
            const collections = payload.data?.collections;

            if (!Array.isArray(collections)) {
                throw new Error('Format koleksi pribadi tidak sesuai.');
            }

            userCollectionItems = collections;
            userCollectionIds = new Set(collections.map((media) => media.id));
            setPanelStatus(userCollectionStatus, '');
            renderUserCollection();
            renderMedia();
        } catch (error) {
            console.error('Gagal memuat koleksi pribadi:', error);
            setPanelStatus(userCollectionStatus, error.message || 'Koleksi pribadi gagal dimuat.', true);
        }
    };

    const renderSelectedUserCollection = (collections) => {
        selectedUserGrid.replaceChildren();

        if (collections.length === 0) {
            const emptyState = document.createElement('p');
            emptyState.className = 'empty-state';
            emptyState.textContent = 'User ini belum menyimpan media apa pun.';
            selectedUserGrid.append(emptyState);
            return;
        }

        collections.forEach((media) => {
            const card = document.createElement('article');
            card.className = 'admin-selected-user-card';

            const title = document.createElement('h3');
            title.textContent = media.title || 'Tanpa judul';

            const details = document.createElement('p');
            details.textContent = [
                media.type,
                media.release_year,
                media.genre,
                media.episodes ? `${media.episodes} episode` : null,
            ].filter(Boolean).join(' · ');

            card.append(title, details);
            selectedUserGrid.append(card);
        });
    };

    const viewUserCollection = async (user) => {
        const requestId = ++selectedUserRequestId;
        selectedUserCollection.hidden = false;
        selectedUserTitle.textContent = `Koleksi ${user.name}`;
        selectedUserGrid.replaceChildren();
        setPanelStatus(selectedUserStatus, 'Memuat koleksi user...');
        selectedUserCollection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });

        try {
            const payload = await apiRequest(`/api/users/${user.id}/collections`);
            const collections = payload.data?.collections;

            if (!Array.isArray(collections)) {
                throw new Error('Format koleksi user tidak sesuai.');
            }

            if (requestId !== selectedUserRequestId) {
                return;
            }

            setPanelStatus(selectedUserStatus, '');
            renderSelectedUserCollection(collections);
        } catch (error) {
            if (requestId !== selectedUserRequestId) {
                return;
            }

            console.error('Gagal memuat koleksi user:', error);
            setPanelStatus(selectedUserStatus, error.message || 'Koleksi user gagal dimuat.', true);
        }
    };

    const renderUserCollections = (users) => {
        adminUsersList.replaceChildren();

        users.forEach((user) => {
            const card = document.createElement('article');
            card.className = 'admin-user-card';

            const heading = document.createElement('div');
            heading.className = 'admin-user-heading';

            const identity = document.createElement('div');
            const name = document.createElement('strong');
            name.textContent = user.name;
            const identifier = document.createElement('p');
            identifier.className = 'admin-user-email';
            identifier.textContent = `Pengguna #${user.id}`;
            identity.append(name, identifier);

            const role = document.createElement('span');
            role.className = 'admin-user-role';
            role.textContent = user.role;
            heading.append(identity, role);

            const collectionSection = document.createElement('div');
            collectionSection.className = 'admin-user-collection';
            const collectionHeading = document.createElement('h4');
            const collections = Array.isArray(user.collections) ? user.collections : [];
            collectionHeading.textContent = `Koleksi (${collections.length})`;
            collectionSection.append(collectionHeading);

            if (collections.length === 0) {
                const emptyMessage = document.createElement('p');
                emptyMessage.textContent = 'Belum ada film di koleksi.';
                collectionSection.append(emptyMessage);
            }

            const actions = document.createElement('div');
            actions.className = 'media-card-actions';
            actions.append(createMediaAction('Lihat koleksi user', () => viewUserCollection(user)));
            collectionSection.append(actions);
            card.append(heading, collectionSection);
            adminUsersList.append(card);
        });
    };

    const loadUserCollections = async () => {
        if (currentUser?.role !== 'admin' && currentUser?.role !== 'creator') {
            return;
        }

        setPanelStatus(adminUsersStatus, 'Memuat data pengguna...');

        try {
            const payload = await apiRequest('/api/users');

            if (!Array.isArray(payload.data)) {
                throw new Error('Format daftar pengguna tidak sesuai.');
            }

            renderUserCollections(payload.data);
            setPanelStatus(adminUsersStatus, payload.data.length ? '' : 'Belum ada pengguna.');
        } catch (error) {
            console.error('Gagal memuat koleksi pengguna:', error);
            setPanelStatus(adminUsersStatus, error.message || 'Data pengguna gagal dimuat.', true);
        }
    };

    updateRoleViews = (user) => {
        const isAdmin = user?.role === 'admin';
        const isUser = user?.role === 'user';
        const isManager = isAdmin || user?.role === 'creator';

        adminPanel.hidden = !isManager;
        creatorStudioLink.hidden = !isManager;
        footerCreatorStudioLink.hidden = !isManager;
        creatorStudioSection.hidden = !isManager;
        userCollectionPanel.hidden = !isUser;
        userCollectionItems = [];
        userCollectionIds = new Set();
        userCollectionGrid.replaceChildren();

        if (!isManager) {
            adminUsersList.replaceChildren();
            setPanelStatus(adminUsersStatus, '');
            selectedUserRequestId += 1;
            selectedUserCollection.hidden = true;
            selectedUserGrid.replaceChildren();
            setPanelStatus(selectedUserStatus, '');
        }

        renderMedia();
    };

    enforceCreatorStudioGuard = () => {
        if (window.location.hash !== '#creator-studio' || canManageMedia()) {
            return;
        }

        window.location.hash = '#jelajahi';

        if (currentUser) {
            void logoutCurrentUser(
                'Akses ditolak. Anda telah logout karena tidak memiliki akses ke Creator Studio.',
            );
            return;
        }

        const message = 'Akses ditolak. Silakan masuk dengan akun creator atau admin untuk membuka Creator Studio.';
        setAuthFeedback(message, true);
        loginError.textContent = message;
        loginError.hidden = false;

        if (!loginDialog.open) {
            loginDialog.showModal();
        }
    };

    window.addEventListener('hashchange', enforceCreatorStudioGuard);

    refreshRoleData = async (user) => {
        if (user.role === 'admin' || user.role === 'creator') {
            await loadUserCollections();
        } else if (user.role === 'user') {
            await loadUserCollection();
        }
    };

    const addToUserCollection = async (media) => {
        if (currentUser?.role !== 'user') {
            return;
        }

        try {
            const payload = await apiRequest(
                `/api/users/${currentUser.id}/collections/${media.id}`,
                { method: 'POST' },
            );
            setAuthFeedback(payload.message || 'Film ditambahkan ke koleksi pribadi.');
            await loadUserCollection();
        } catch (error) {
            console.error('Gagal menambahkan film ke koleksi:', error);
            setAuthFeedback(error.message || 'Film gagal ditambahkan ke koleksi.', true);
        }
    };

    const removeFromUserCollection = async (media) => {
        if (currentUser?.role !== 'user') {
            return;
        }

        try {
            const payload = await apiRequest(
                `/api/users/${currentUser.id}/collections/${media.id}`,
                { method: 'DELETE' },
            );
            setAuthFeedback(payload.message || 'Film dihapus dari koleksi pribadi.');
            await loadUserCollection();
        } catch (error) {
            console.error('Gagal menghapus film dari koleksi:', error);
            setAuthFeedback(error.message || 'Film gagal dihapus dari koleksi.', true);
        }
    };

    const openMediaDialog = (media = null) => {
        editingMedia = media;
        mediaForm.reset();
        resetFormErrors(mediaForm);
        mediaDialogTitle.textContent = media ? 'Edit media' : 'Tambah media';
        mediaFormSubmit.textContent = media ? 'Simpan perubahan' : 'Simpan media';
        mediaFormHint.hidden = !media;

        if (media) {
            ['title', 'description', 'genre', 'episodes', 'release_year', 'type'].forEach((field) => {
                mediaForm.elements[field].value = media[field] ?? '';
            });
        }

        mediaDialog.showModal();
    };

    const deleteMedia = (media) => {
        pendingDeleteMedia = media;
        deleteMediaMessage.textContent = `Yakin ingin menghapus "${media.title}" dari katalog?`;
        deleteMediaDialog.returnValue = '';
        deleteMediaDialog.showModal();
    };

    const confirmDeleteMedia = async (media) => {
        try {
            const payload = await apiRequest(`/api/media/${media.id}`, { method: 'DELETE' });
            setAuthFeedback(payload.message || 'Media berhasil dihapus.');
            await loadMedia();
            await loadUserCollections();
        } catch (error) {
            console.error('Gagal menghapus media:', error);
            setAuthFeedback(error.message || 'Media gagal dihapus.', true);
        }
    };

    creatorMediaOpenButton.addEventListener('click', () => openMediaDialog());
    mediaDialogClose.addEventListener('click', () => mediaDialog.close());
    selectedUserClose.addEventListener('click', () => {
        selectedUserRequestId += 1;
        selectedUserCollection.hidden = true;
        selectedUserGrid.replaceChildren();
        setPanelStatus(selectedUserStatus, '');
    });
    deleteMediaDialog.addEventListener('close', () => {
        const media = pendingDeleteMedia;
        pendingDeleteMedia = null;

        if (media && deleteMediaDialog.returnValue === 'confirm') {
            void confirmDeleteMedia(media);
        }
    });
    deleteMediaDialog.addEventListener('click', (event) => {
        if (event.target === deleteMediaDialog) {
            deleteMediaDialog.close();
        }
    });
    mediaDialog.addEventListener('click', (event) => {
        if (event.target === mediaDialog) {
            mediaDialog.close();
        }
    });

    mediaForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        mediaFormSubmit.disabled = true;
        mediaFormSubmit.dataset.loading = 'true';
        mediaFormSubmit.setAttribute('aria-busy', 'true');
        mediaSaveLoading.hidden = false;
        mediaDialog.setAttribute('aria-busy', 'true');
        resetFormErrors(mediaForm);
        mediaFormSubmit.textContent = 'Menyimpan...';

        const values = {
            title: mediaForm.elements.title.value.trim(),
            description: mediaForm.elements.description.value.trim(),
            genre: mediaForm.elements.genre.value.trim(),
            episodes: Number(mediaForm.elements.episodes.value),
            release_year: Number(mediaForm.elements.release_year.value),
            type: mediaForm.elements.type.value.trim(),
        };
        const imageFile = mediaImageInput.files?.[0];
        const wasEditing = Boolean(editingMedia);
        const loadingStartedAt = performance.now();
        let saveSucceeded = false;

        try {
            let payload;

            if (editingMedia) {
                const changes = Object.fromEntries(
                    Object.entries(values).filter(([field, value]) => {
                        const original = editingMedia[field];
                        return value !== (typeof value === 'number' ? Number(original) : original);
                    }),
                );

                if (Object.keys(changes).length === 0 && !imageFile) {
                    throw new Error('Belum ada bagian yang diubah.');
                }

                if (imageFile) {
                    const body = new FormData();
                    Object.entries(changes).forEach(([field, value]) => body.append(field, String(value)));
                    body.append('image', imageFile);
                    body.append('_method', 'PATCH');
                    payload = await apiRequest(`/api/media/${editingMedia.id}`, {
                        method: 'POST',
                        body,
                    });
                } else if (Object.keys(changes).length > 0) {
                    payload = await apiRequest(`/api/media/${editingMedia.id}`, {
                        method: 'PATCH',
                        body: changes,
                    });
                }
            } else {
                if (imageFile) {
                    const body = new FormData();
                    Object.entries(values).forEach(([field, value]) => body.append(field, String(value)));
                    body.append('image', imageFile);
                    payload = await apiRequest('/api/media', {
                        method: 'POST',
                        body,
                    });
                } else {
                    payload = await apiRequest('/api/media', {
                        method: 'POST',
                        body: values,
                    });
                }
            }

            setAuthFeedback(payload.message || (wasEditing ? 'Data media berhasil diperbarui.' : 'Media berhasil ditambahkan.'));
            await loadMedia();
            await loadUserCollections();
            saveSucceeded = true;
        } catch (error) {
            console.error('Gagal menyimpan media:', error);
            showFormError(mediaForm, error);
        } finally {
            const remainingLoadingTime = 2000 - (performance.now() - loadingStartedAt);

            if (remainingLoadingTime > 0) {
                await new Promise((resolve) => window.setTimeout(resolve, remainingLoadingTime));
            }

            mediaFormSubmit.disabled = false;
            delete mediaFormSubmit.dataset.loading;
            mediaFormSubmit.removeAttribute('aria-busy');
            mediaSaveLoading.hidden = true;
            mediaDialog.removeAttribute('aria-busy');
            if (saveSucceeded) {
                mediaDialog.close();
                mediaForm.reset();
                editingMedia = null;
            }
            mediaFormSubmit.textContent = editingMedia ? 'Simpan perubahan' : 'Simpan media';
        }
    });

    searchInput.addEventListener('input', () => {
        activeSearch = searchInput.value.trim().toLowerCase();
        renderMedia();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && !['INPUT', 'TEXTAREA'].includes(document.activeElement?.tagName)) {
            event.preventDefault();
            searchInput.focus();
        }
    });

    loadMedia();
}
