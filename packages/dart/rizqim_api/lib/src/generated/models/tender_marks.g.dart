// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_marks.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TenderMarks _$TenderMarksFromJson(Map<String, dynamic> json) => TenderMarks(
  paymentUuid: json['payment_uuid'] as String,
  registered: json['registered'] as String,
  paid: json['paid'] as String,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$TenderMarksToJson(TenderMarks instance) =>
    <String, dynamic>{
      'payment_uuid': instance.paymentUuid,
      'registered': instance.registered,
      'paid': instance.paid,
      'amount': instance.amount,
    };
