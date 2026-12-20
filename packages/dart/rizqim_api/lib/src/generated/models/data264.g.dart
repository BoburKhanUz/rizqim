// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data264.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data264 _$Data264FromJson(Map<String, dynamic> json) => Data264(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data264ToJson(Data264 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
