// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data405.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data405 _$Data405FromJson(Map<String, dynamic> json) => Data405(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data405ToJson(Data405 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
