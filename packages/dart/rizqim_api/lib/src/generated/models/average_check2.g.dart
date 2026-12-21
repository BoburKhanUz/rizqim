// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'average_check2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

AverageCheck2 _$AverageCheck2FromJson(Map<String, dynamic> json) =>
    AverageCheck2(
      absolute: json['absolute'] as String,
      percent: (json['percent'] as num?)?.toInt(),
    );

Map<String, dynamic> _$AverageCheck2ToJson(AverageCheck2 instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
