// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data322.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data322 _$Data322FromJson(Map<String, dynamic> json) => Data322(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data322ToJson(Data322 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
