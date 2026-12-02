FROM node:26-bookworm-slim

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci --engine-strict

COPY . .

EXPOSE 5173

CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0", "--port", "5173", "--strictPort"]