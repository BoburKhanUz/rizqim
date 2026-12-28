// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data365.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data365 _$Data365FromJson(Map<String, dynamic> json) => Data365(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data365ToJson(Data365 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
