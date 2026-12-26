<?php
declare(strict_types=1);
namespace App\Ai;

final class MockClient implements AiClient
{
    public function name(): string { return 'mock'; }
    public function model(): string { return 'mock-ritm-v1'; }

    public function complete(string $system,string $user,array $options=[]): array
    {
        if (str_contains($user,'[[mock:fail]]')) throw new AiException('Имитация сбоя AI (mock)',503,true);
        $title=$this->field($user,'Название');
        $description=$this->field($user,'Описание');
        $text=match($options['feature'] ?? '') {
            'summary'=>'Резюме (mock): «'.$title.'», '.$this->field($user,'Тип').', статус: '.$this->field($user,'Статус').'. '.mb_substr($description,0,160),
            'describe'=>'Описание (mock): занятие «'.$title.'» включает разминку и основную часть. Инструктор объясняет последовательность упражнений и завершает занятие.',
            'classify'=>str_contains($user,'[[mock:badjson]]')?'некорректный JSON':$this->classify($title,$description),
            'preparation'=>str_contains($user,'[[mock:badjson]]')?'некорректный JSON':json_encode(['steps'=>['Уточнить время и зал.','Подготовить спортивную одежду.','Взять бутылку воды.']],JSON_UNESCAPED_UNICODE),
            'ask'=>$this->ask($user),
            'schedule_summary'=>'Резюме расписания (mock): '.$this->field($user,'Тренер').', '.$this->field($user,'Итого').'.',
            default=>'Ответ mock: '.mb_substr($user,0,80)
        };
        return ['text'=>$text,'input_tokens'=>intdiv(mb_strlen($system)+mb_strlen($user),4),'output_tokens'=>intdiv(mb_strlen($text),4)];
    }

    private function field(string $user,string $name): string
    {
        return preg_match('/^'.preg_quote($name,'/').': (.*)$/mu',$user,$m)?trim($m[1]):'';
    }

    private function classify(string $title,string $description): string
    {
        $input=mb_strtolower($title.' '.$description);
        $intensity=preg_match('/силов|вынослив|функцион/u',$input)?'high':(preg_match('/йог|мягк|стретч/u',$input)?'low':'medium');
        preg_match_all('/[\p{L}]{3,}/u',mb_strtolower($title),$m);
        $tags=array_slice(array_values(array_unique(array_map(fn($t)=>mb_substr($t,0,30),$m[0]))),0,3)?:['фитнес'];
        return json_encode(['intensity'=>$intensity,'tags'=>$tags,'reason'=>'Ключевые слова в содержимом (mock)'],JSON_UNESCAPED_UNICODE);
    }

    private function ask(string $user): string
    {
        preg_match_all('/^\[#(\d+)\] (.*?) \|/mu',$user,$m,PREG_SET_ORDER);
        if (!$m) return 'В найденных занятиях ответа нет (mock).';
        return 'По найденным занятиям (mock): '.implode(', ',array_map(fn($x)=>'«'.$x[2].'» [#'.$x[1].']',array_slice($m,0,3))).'.';
    }
}
