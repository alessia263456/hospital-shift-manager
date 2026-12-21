FROM node:22-alpine AS build
WORKDIR /app
ARG VITE_REVERB_APP_KEY=p47-marketplace
ENV VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

FROM nginx:1.27-alpine
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
