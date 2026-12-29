// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_marks3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TenderMarks3 _$TenderMarks3FromJson(Map<String, dynamic> json) => TenderMarks3(
  paymentUuid: json['payment_uuid'] as String,
  registered: json['registered'] as String,
  paid: json['paid'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$TenderMarks3ToJson(TenderMarks3 instance) =>
    <String, dynamic>{
      'payment_uuid': instance.paymentUuid,
      'registered': instance.registered,
      'paid': instance.paid,
      'amount': instance.amount,
    };
