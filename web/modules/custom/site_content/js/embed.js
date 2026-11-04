((Drupal, once) => {
  const listeners = new WeakMap();
  Drupal.behaviors.siteEmbed = {
    attach(context) {
      once('site-embed', '.sc-embed-frame', context).forEach((frame) => {
        if (frame.dataset.autofit !== '1') return;
        const resize = (event) => {
          if (event.source !== frame.contentWindow || event.origin !== 'null') return;
          const data = event.data;
          if (!data || data.type !== 'site-embed-height' || typeof data.height !== 'number' || !Number.isFinite(data.height)) return;
          const height = Math.max(100, Math.min(20000, Math.ceil(data.height)));
          if (frame.height !== String(height)) frame.height = String(height);
        };
        const request = () => frame.contentWindow?.postMessage({type: 'site-embed-measure'}, '*');
        listeners.set(frame, {resize, request});
        frame.addEventListener('load', request);
        window.addEventListener('message', resize);
        request();
      });
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') return;
      once.remove('site-embed', '.sc-embed-frame', context).forEach((frame) => {
        const handlers = listeners.get(frame);
        if (handlers) {
          window.removeEventListener('message', handlers.resize);
          frame.removeEventListener('load', handlers.request);
        }
        listeners.delete(frame);
      });
    }
  };
})(Drupal, once);
