// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data341.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data341 _$Data341FromJson(Map<String, dynamic> json) => Data341(
  already: json['already'] as bool,
  writeoff: Writeoff2.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data341ToJson(Data341 instance) => <String, dynamic>{
  'already': instance.already,
  'writeoff': instance.writeoff,
};
