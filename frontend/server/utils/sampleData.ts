import { readFile } from 'node:fs/promises'
import { join } from 'node:path'
import type { H3Event } from 'h3'

/** Reads a JSON file from the data/ folder shared with the backend. */
export async function readSampleDataFile<T>(event: H3Event, file: string): Promise<T> {
  const { sampleDataDir } = useRuntimeConfig(event)
  const content = await readFile(join(sampleDataDir, file), 'utf8')

  return JSON.parse(content) as T
}
