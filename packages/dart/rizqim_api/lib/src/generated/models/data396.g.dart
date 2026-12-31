// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data396.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data396 _$Data396FromJson(Map<String, dynamic> json) => Data396(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data396ToJson(Data396 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
