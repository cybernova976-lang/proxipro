import { render } from './render.js';
import { analyse } from './analyse.js';
import { guidance } from './guide.js';

self.onmessage = ({ data }) => {
    if (data.live) {
        self.postMessage(guidance(data.image,data.seed));
        return;
    }
    if (data.detail) {
        self.postMessage(analyse(data.image, data.detail, data.hint, data.seed));
        return;
    }
    const output = render(data);
    self.postMessage(output, [output.data.buffer]);
};
