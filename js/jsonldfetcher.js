((Drupal, once) => {
  Drupal.behaviors.aiJsonld = {
    attach(context) {
      once('ai-jsonld', '.ai-jsonld', context).forEach((wrapper) => {
        const { generateUrl, approveUrl, langcode } = wrapper.dataset;
        const draft = wrapper.querySelector('.ai-jsonld__draft');
        const live = wrapper.querySelector('.ai-jsonld__live');
        const status = wrapper.querySelector('.ai-jsonld__status');
        const message = wrapper.querySelector('.ai-jsonld__message');
        const buttons = wrapper.querySelectorAll('button');
        const template = wrapper.querySelector('.ai-jsonld__template');
        const generateParams = (extra) => (template ? { template: template.value, ...extra } : extra);

        const post = async (url, params) => {
          buttons.forEach((button) => { button.disabled = true; });
          message.textContent = Drupal.t('Working…');
          try {
            const response = await fetch(url, {
              method: 'POST',
              body: new URLSearchParams({ langcode: langcode || '', ...params }),
            });
            const data = await response.json();
            message.textContent = data.message || '';
            if (data.status) {
              status.textContent = Drupal.t('Status: @status', { '@status': data.status });
            }
            return response.ok ? data : null;
          }
          catch (error) {
            message.textContent = Drupal.t('Request failed.');
            return null;
          }
          finally {
            buttons.forEach((button) => { button.disabled = false; });
          }
        };

        const generate = wrapper.querySelector('.ai-jsonld__generate');
        if (generate && generateUrl) {
          generate.addEventListener('click', async () => {
            let data = await post(generateUrl, generateParams({}));
            if (data && !data.generated && window.confirm(Drupal.t('The page and template have not changed since the last generation. Generate anyway? This uses AI tokens.'))) {
              data = await post(generateUrl, generateParams({ force: '1' }));
            }
            if (data && data.draft) {
              draft.value = data.draft;
            }
          });
        }

        const approve = wrapper.querySelector('.ai-jsonld__approve');
        if (approve && approveUrl) {
          approve.addEventListener('click', async () => {
            if (!draft.value.trim()) {
              message.textContent = Drupal.t('There is no draft to approve.');
              return;
            }
            const data = await post(approveUrl, { json: draft.value });
            if (data) {
              live.value = data.approved;
              draft.value = '';
            }
          });
        }
      });
    },
  };
})(Drupal, once);
