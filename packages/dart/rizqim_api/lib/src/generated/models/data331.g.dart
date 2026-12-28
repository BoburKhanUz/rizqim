// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data331.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data331 _$Data331FromJson(Map<String, dynamic> json) => Data331(
  replayed: json['replayed'] as bool,
  writeoff: Writeoff.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data331ToJson(Data331 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'writeoff': instance.writeoff,
};
