FROM nginx:1.27-alpine

RUN rm /etc/nginx/conf.d/default.conf

COPY docker/nginx/lexroute.conf /etc/nginx/conf.d/lexroute.conf

EXPOSE 80
