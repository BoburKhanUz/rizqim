// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data381.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data381 _$Data381FromJson(Map<String, dynamic> json) => Data381(
  qrs: (json['qrs'] as List<dynamic>)
      .map((e) => Qrs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data381ToJson(Data381 instance) => <String, dynamic>{
  'qrs': instance.qrs,
};
