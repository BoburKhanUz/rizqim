// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data372.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data372 _$Data372FromJson(Map<String, dynamic> json) => Data372(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data372ToJson(Data372 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
