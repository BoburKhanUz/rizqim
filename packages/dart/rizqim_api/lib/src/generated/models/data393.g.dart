// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data393.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data393 _$Data393FromJson(Map<String, dynamic> json) => Data393(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data393ToJson(Data393 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
