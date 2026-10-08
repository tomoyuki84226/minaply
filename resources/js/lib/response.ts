export async function responseMessage(response: Response): Promise<string> {
    const body = (await response.json().catch(() => null)) as { message?: string } | null;

    return body?.message ?? '処理に失敗しました。時間をおいてもう一度お試しください。';
}
