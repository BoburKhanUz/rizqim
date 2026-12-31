// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data397.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data397 _$Data397FromJson(Map<String, dynamic> json) => Data397(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data397ToJson(Data397 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
