import { render } from './render.js';

self.onmessage = ({ data }) => {
    const output = render(data);
    self.postMessage(output, [output.data.buffer]);
};
