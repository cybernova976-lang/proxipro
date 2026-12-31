import { render } from './render.js';
import { analyse } from './analyse.js';
import { guidance } from './guide.js';

self.onmessage = ({ data }) => {
    if (data.boot) return self.postMessage({ready:true});
    if (data.live) {
        self.postMessage(guidance(data.image,data.seed,data.card,data.source));
        return;
    }
    if (data.detail) {
        self.postMessage(analyse(data.image, data.detail, data.hint, data.seed, data.card));
        return;
    }
    const output = render(data);
    self.postMessage(output, [output.data.buffer]);
};
