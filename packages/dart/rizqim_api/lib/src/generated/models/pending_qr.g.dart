// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pending_qr.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

PendingQr _$PendingQrFromJson(Map<String, dynamic> json) => PendingQr(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
);

Map<String, dynamic> _$PendingQrToJson(PendingQr instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
};
