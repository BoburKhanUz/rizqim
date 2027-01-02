// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data419.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data419 _$Data419FromJson(Map<String, dynamic> json) => Data419(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data419ToJson(Data419 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
