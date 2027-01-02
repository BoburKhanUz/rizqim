// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data437.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data437 _$Data437FromJson(Map<String, dynamic> json) => Data437(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data437ToJson(Data437 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
