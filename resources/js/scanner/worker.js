import { render } from './render.js';
import { analyse } from './analyse.js';

self.onmessage = ({ data }) => {
    if (data.detail) {
        self.postMessage(analyse(data.image, data.detail));
        return;
    }
    const output = render(data);
    self.postMessage(output, [output.data.buffer]);
};
