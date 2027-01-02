// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data429.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data429 _$Data429FromJson(Map<String, dynamic> json) => Data429(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data429ToJson(Data429 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
