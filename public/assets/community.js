(() => {
    const matchPicker = document.querySelector('.community-composer select[name="match_id"]');
    const matchPreview = document.querySelector('#selected-match-preview');
    if (matchPicker && matchPreview) {
        const previewMatch = matchPicker.value;
        matchPicker.addEventListener('change', () => {
            matchPreview.hidden = matchPicker.value !== previewMatch;
        });
    }

    const morePosts = document.querySelector('#community-more');
    const postList = document.querySelector('#community-posts');

    if (morePosts && postList) {
        let loading = false;
        morePosts.addEventListener('click', async (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (loading) return;

            loading = true;
            morePosts.textContent = 'Loading…';
            morePosts.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(morePosts.href);
                if (!response.ok) throw new Error('Could not load posts.');
                const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                const nextPage = html.querySelector('#community-posts');
                if (!nextPage || html.querySelector('.community-feed .notice.error')) {
                    window.location.assign(morePosts.href);
                    return;
                }
                const newPosts = [...nextPage.children];
                postList.append(...newPosts);
                newPosts[0]?.focus();
                const nextLink = html.querySelector('#community-more');
                if (nextLink) {
                    morePosts.href = nextLink.href;
                } else {
                    morePosts.remove();
                }
            } catch {
                window.location.assign(morePosts.href);
            } finally {
                loading = false;
                morePosts.textContent = 'Load more posts';
                morePosts.removeAttribute('aria-busy');
            }
        });
    }
})();
