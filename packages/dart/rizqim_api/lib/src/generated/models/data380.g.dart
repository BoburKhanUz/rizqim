// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data380.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data380 _$Data380FromJson(Map<String, dynamic> json) => Data380(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data380ToJson(Data380 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
