// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data353.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data353 _$Data353FromJson(Map<String, dynamic> json) => Data353(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data353ToJson(Data353 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
