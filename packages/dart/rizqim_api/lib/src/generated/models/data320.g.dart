// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data320.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data320 _$Data320FromJson(Map<String, dynamic> json) => Data320(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data320ToJson(Data320 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
