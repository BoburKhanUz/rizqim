// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data315.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data315 _$Data315FromJson(Map<String, dynamic> json) => Data315(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data315ToJson(Data315 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
