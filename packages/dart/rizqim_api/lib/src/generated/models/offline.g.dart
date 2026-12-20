// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'offline.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Offline _$OfflineFromJson(Map<String, dynamic> json) => Offline(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$OfflineToJson(Offline instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
};
