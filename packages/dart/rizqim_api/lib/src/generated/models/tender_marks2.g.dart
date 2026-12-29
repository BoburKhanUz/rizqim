// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_marks2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TenderMarks2 _$TenderMarks2FromJson(Map<String, dynamic> json) => TenderMarks2(
  paymentUuid: json['payment_uuid'] as String,
  registered: json['registered'] as String,
  paid: json['paid'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$TenderMarks2ToJson(TenderMarks2 instance) =>
    <String, dynamic>{
      'payment_uuid': instance.paymentUuid,
      'registered': instance.registered,
      'paid': instance.paid,
      'amount': instance.amount,
    };
