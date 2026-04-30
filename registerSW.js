if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.getRegistrations().then((registrations) => {
      let reload = false;
      for (let registration of registrations) {
        registration.unregister();
        reload = true;
      }
      if (reload) {
        window.location.reload(true);
      }
    });
  });
}