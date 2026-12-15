import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Bot, Check, MessageCircle } from 'lucide-react';

/**
 * Hero visual: a stylised WhatsApp conversation ending in a "Potencial"
 * handover card. Pure CSS (no images), so it stays crisp and cheap.
 */
export default function ProductVisual() {
    return (
        <div
            data-cy="product-visual"
            className="relative mx-auto w-full max-w-md"
        >
            <Card className="overflow-hidden rounded-2xl border-0 bg-card shadow-2xl">
                <div className="flex items-center gap-2 border-b bg-muted/60 px-4 py-3">
                    <span className="flex size-8 items-center justify-center rounded-full bg-primary text-primary-foreground">
                        <MessageCircle className="size-4" />
                    </span>
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold">
                            Conversa com lead
                        </p>
                        <p className="text-xs text-muted-foreground">
                            WhatsApp Business
                        </p>
                    </div>
                    <Badge className="ml-auto" variant="secondary">
                        Ao vivo
                    </Badge>
                </div>

                <CardContent className="space-y-3 pt-4">
                    <div className="flex justify-end">
                        <div className="flex max-w-[85%] gap-2 rounded-xl rounded-tr-sm bg-primary px-3 py-2 text-sm text-primary-foreground">
                            <Bot className="mt-0.5 size-4 shrink-0" />
                            <span>
                                Olá, Marina! Sou o assistente da Vestta. Vi que
                                você tem uma loja de moda e queria entender como
                                você vende hoje. Posso te mostrar como lojas
                                como a sua vendem mais no Instagram?
                            </span>
                        </div>
                    </div>

                    <div className="flex">
                        <div className="max-w-[80%] rounded-xl rounded-tl-sm bg-muted px-3 py-2 text-sm">
                            Olá! Hoje eu divulgo pelo Instagram, mas não sei se
                            o retorno vale o investimento.
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <div className="flex max-w-[85%] gap-2 rounded-xl rounded-tr-sm bg-primary px-3 py-2 text-sm text-primary-foreground">
                            <Bot className="mt-0.5 size-4 shrink-0" />
                            <span>
                                Faz sentido. Lojas de moda costumam ver retorno
                                em 30 dias com tráfego pago. Quer que eu te
                                mostre como funciona?
                            </span>
                        </div>
                    </div>

                    <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-900">
                        <Check className="size-4 shrink-0 text-emerald-600" />
                        <span className="font-medium">
                            Lead qualificado como Potencial
                        </span>
                    </div>

                    <Button className="w-full" size="sm">
                        Assumir conversa
                    </Button>
                </CardContent>
            </Card>
        </div>
    );
}
