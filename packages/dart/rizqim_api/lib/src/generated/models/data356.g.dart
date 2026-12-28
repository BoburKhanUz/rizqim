// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data356.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data356 _$Data356FromJson(Map<String, dynamic> json) => Data356(
  warnings: (json['warnings'] as List<dynamic>)
      .map((e) => Warnings22.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data356ToJson(Data356 instance) => <String, dynamic>{
  'warnings': instance.warnings,
};
