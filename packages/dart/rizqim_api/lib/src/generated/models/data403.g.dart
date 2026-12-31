// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data403.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data403 _$Data403FromJson(Map<String, dynamic> json) => Data403(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data403ToJson(Data403 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
