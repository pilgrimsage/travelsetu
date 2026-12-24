import { ref } from 'vue';
import { postForm } from '@/lib/http';
import { notice } from '@/lib/notice';

/** Cover and day photos: upload one, or pick one from the library. */
export function usePhotos(content) {
    const busy = ref(null);
    const library = ref(false);
    const target = ref('cover');
    const put = (at, path) => (at === 'cover' ? (content().cover = path) : (content().days[at].photo = path));
    async function upload(at, file) {
        busy.value = at;
        try {
            put(at, (await postForm(route('itineraries.photo'), { photo: file })).path);
        } catch (error) {
            notice(error.message, 'error');
        }
        busy.value = null;
    }
    const choose = (at) => ((target.value = at), (library.value = true));
    const pick = (path) => (put(target.value, path), (library.value = false));

    return { busy, library, upload, choose, pick };
}

/** Stretch or shorten the plan. The last day, the way home, stays last. */
export function changeDays(content, step) {
    const days = content.days;
    if (step > 0)
        days.splice(Math.max(0, days.length - 1), 0, {
            title: 'Free day',
            drive: '',
            photo: null,
            lines: ['A day at leisure. Write the plan here.'],
        });
    else if (days.length > 1) days.splice(Math.max(0, days.length - 2), 1);
}
