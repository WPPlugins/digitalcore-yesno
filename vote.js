(() => {
  'use strict';
  const thank = 'ご協力ありがとうございます。';
  const pending = '送信中です。';
  const uncertain = '送信結果を確認できませんでした。投票が反映されている場合があります。';

  document.querySelectorAll('.ame-helpful-vote').forEach((group) => {
    const postId = Number(group.dataset.postId);
    const buttons = group.querySelectorAll('button[data-choice]');
    const status = group.querySelector('[role="status"]');
    let endpoint;
    try {
      endpoint = new URL(group.dataset.endpoint, window.location.href);
    } catch {
      return;
    }
    if (!Number.isSafeInteger(postId) || postId < 1 || endpoint.origin !== window.location.origin || !status) {
      return;
    }

    const key = 'ame-helpful-vote:v1:' + group.dataset.site + ':' + postId;
    let busy = false;
    let completed = false;

    const disable = (value) => {
      buttons.forEach((button) => {
        if (value) button.setAttribute('aria-disabled', 'true');
        else button.removeAttribute('aria-disabled');
      });
    };
    const finish = () => {
      completed = true;
      disable(true);
      status.textContent = thank;
    };
    const alreadyVoted = () => {
      try {
        return window.localStorage.getItem(key) === '1';
      } catch {
        return false;
      }
    };

    if (alreadyVoted()) finish();
    window.addEventListener('storage', (event) => {
      if (event.key === key && event.newValue === '1') finish();
    });

    buttons.forEach((button) => {
      button.addEventListener('click', async () => {
        if (busy || completed) return;
        if (alreadyVoted()) {
          finish();
          return;
        }
        const choice = button.dataset.choice;
        if (choice !== 'yes' && choice !== 'no') return;

        busy = true;
        disable(true);
        status.textContent = pending;
        try {
          const result = await fetch(endpoint.href, {
            method: 'POST',
            mode: 'same-origin',
            credentials: 'omit',
            cache: 'no-store',
            redirect: 'error',
            headers: {
              'Content-Type': 'application/json',
              'X-Ame-Helpful-Vote': '1'
            },
            body: JSON.stringify({ post_id: postId, choice })
          });
          if (result.status !== 204) throw new Error('Vote not confirmed');
          try {
            window.localStorage.setItem(key, '1');
          } catch {
            // Voting still works; this browser may not remember it after reload.
          }
          finish();
        } catch {
          if (!completed) {
            status.textContent = uncertain;
            disable(false);
          }
        } finally {
          busy = false;
        }
      });
    });
  });
})();
