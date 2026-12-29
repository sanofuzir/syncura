/*
 * Adds a passkey or logs in with one (App\Passkey). An element with data-passkey="create" or "get" and these addresses:
 * data-options gives the options for the device, data-url takes its answer. It stays hidden in a browser without passkeys.
 */
const post = async (url, data) => {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(data),
    });
    if (response.redirected) { // the password has to be confirmed again
        window.location.assign(response.url);
        return new Promise(() => {});
    }
    const answer = await response.json();
    if (!response.ok) {
        throw new Error(answer.error);
    }
    return answer;
};

async function run(box) {
    const create = box.dataset.passkey === 'create';
    const options = await post(box.dataset.options, {});
    const credential = create
        ? await navigator.credentials.create({ publicKey: PublicKeyCredential.parseCreationOptionsFromJSON(options) })
        : await navigator.credentials.get({ publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options) });
    const { url } = await post(box.dataset.url, { ...credential.toJSON(), name: box.querySelector('[name=name]')?.value });
    window.location.assign(url);
}

if (window.PublicKeyCredential?.parseCreationOptionsFromJSON) {
    document.querySelectorAll('[data-passkey]').forEach((box) => {
        box.hidden = false;
        const error = box.querySelector('[data-error]');
        const button = box.querySelector('button');
        button.addEventListener('click', async () => {
            error.hidden = true;
            button.disabled = true;
            try {
                await run(box);
            } catch (e) {
                // DOMException: the person cancelled, or the device has no passkey for this site.
                error.textContent = e instanceof DOMException ? box.dataset.failed : e.message || box.dataset.failed;
                error.hidden = false;
            } finally {
                button.disabled = false;
            }
        });
    });
}
