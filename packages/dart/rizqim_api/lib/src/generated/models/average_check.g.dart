// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'average_check.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

AverageCheck _$AverageCheckFromJson(Map<String, dynamic> json) => AverageCheck(
  absolute: json['absolute'] as String,
  percent: (json['percent'] as num?)?.toInt(),
);

Map<String, dynamic> _$AverageCheckToJson(AverageCheck instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
