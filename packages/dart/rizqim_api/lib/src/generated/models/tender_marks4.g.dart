// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_marks4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TenderMarks4 _$TenderMarks4FromJson(Map<String, dynamic> json) => TenderMarks4(
  paymentUuid: json['payment_uuid'] as String,
  registered: json['registered'] as String,
  paid: json['paid'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$TenderMarks4ToJson(TenderMarks4 instance) =>
    <String, dynamic>{
      'payment_uuid': instance.paymentUuid,
      'registered': instance.registered,
      'paid': instance.paid,
      'amount': instance.amount,
    };
