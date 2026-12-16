FROM node:lts

WORKDIR /app

EXPOSE 3000

# node_modules lives in a named volume; install on start so it tracks package.json.
CMD ["sh", "-c", "npm install && npm run dev -- --host 0.0.0.0 --port 3000"]
