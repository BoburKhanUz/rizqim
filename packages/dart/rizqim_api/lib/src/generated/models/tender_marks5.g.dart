// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_marks5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TenderMarks5 _$TenderMarks5FromJson(Map<String, dynamic> json) => TenderMarks5(
  paymentUuid: json['payment_uuid'] as String,
  registered: json['registered'] as String,
  paid: json['paid'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$TenderMarks5ToJson(TenderMarks5 instance) =>
    <String, dynamic>{
      'payment_uuid': instance.paymentUuid,
      'registered': instance.registered,
      'paid': instance.paid,
      'amount': instance.amount,
    };
