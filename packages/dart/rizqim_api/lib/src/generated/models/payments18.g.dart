// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'payments18.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Payments18 _$Payments18FromJson(Map<String, dynamic> json) => Payments18(
  form: Form.fromJson(json['form'] as String),
  amount: json['amount'] as String,
  prepayment: json['prepayment'] as bool,
  credit: json['credit'] as bool,
  cardType: json['card_type'] as String?,
  transactionId: json['transaction_id'] as String?,
  cardLast4: json['card_last4'] as String?,
);

Map<String, dynamic> _$Payments18ToJson(Payments18 instance) =>
    <String, dynamic>{
      'form': instance.form,
      'amount': instance.amount,
      'prepayment': instance.prepayment,
      'credit': instance.credit,
      'card_type': instance.cardType,
      'transaction_id': instance.transactionId,
      'card_last4': instance.cardLast4,
    };
