// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data306.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data306 _$Data306FromJson(Map<String, dynamic> json) => Data306(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data306ToJson(Data306 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
