// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'average_check3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

AverageCheck3 _$AverageCheck3FromJson(Map<String, dynamic> json) =>
    AverageCheck3(
      absolute: json['absolute'] as String,
      percent: (json['percent'] as num?)?.toInt(),
    );

Map<String, dynamic> _$AverageCheck3ToJson(AverageCheck3 instance) =>
    <String, dynamic>{
      'absolute': instance.absolute,
      'percent': instance.percent,
    };
