Drupal.behaviors.jsonLdFetcher = {
  attach(context) {
    const [generateButton] = once('json-ld', 'input.ai-generate-jsonld-button', context);
    if (generateButton) {
      generateButton.addEventListener('click', function (e) {
        e.preventDefault();
        // Get the node id from the URL.
        const nodeId = window.location.href.match(/\d+/);
        if (nodeId && nodeId.length) {
          // Disable the button to prevent multiple clicks.
          this.disabled = true;
          // Fetch the JSON-LD data from the server.
          fetch(`/ajax/ai_jsonld/${nodeId[0]}/generate`)
            .then(response => response.json())
            .then(data => {
              // Display the JSON-LD data in a textarea.
              const textarea = document.querySelector('textarea.ai-jsonld-textarea');
              if (textarea) {
                textarea.value = JSON.stringify(JSON.parse(data.data), null, 2);
              } else {
                console.error('Textarea for JSON-LD data not found.');
              }
            })
            .catch(error => {
              console.error('Failed to fetch JSON-LD data:', error);
            })
            .finally(() => {
              // Re-enable the button after the fetch is complete.
              this.disabled = false;
            });
        } else {
          console.error('Node ID not found in URL.');
        }
      });
    }
  },
};