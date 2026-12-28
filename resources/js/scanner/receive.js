// One local transfer between tabs. The random channel name stays in the URL fragment.
export function receiveScan(accept, expire) {
    if (!/^#scan-copy-[a-f0-9-]{36}$/.test(location.hash) || !window.BroadcastChannel) return;
    const channel = new BroadcastChannel(location.hash.slice(1));
    history.replaceState(null, '', location.pathname + location.search);
    const timer = setTimeout(() => {
        channel.close();
        expire('Transfert expiré. Ouvrez le PDF téléchargé depuis le scanner.');
    }, 15000);
    channel.onmessage = ({ data }) => {
        if (!(data?.file instanceof File) || data.file.type !== 'application/pdf') return;
        clearTimeout(timer);
        channel.close();
        accept(data.file);
    };
    channel.postMessage('ready');
}
