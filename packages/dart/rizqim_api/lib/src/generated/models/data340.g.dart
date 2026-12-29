// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data340.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data340 _$Data340FromJson(Map<String, dynamic> json) => Data340(
  already: json['already'] as bool,
  writeoff: Writeoff2.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data340ToJson(Data340 instance) => <String, dynamic>{
  'already': instance.already,
  'writeoff': instance.writeoff,
};
