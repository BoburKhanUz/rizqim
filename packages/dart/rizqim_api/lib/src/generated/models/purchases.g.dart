// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'purchases.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Purchases _$PurchasesFromJson(Map<String, dynamic> json) => Purchases(
  uuid: json['uuid'] as String,
  category: json['category'] as String,
  note: json['note'] as String?,
  createdAt: json['created_at'] as String,
  userName: json['user_name'] as String?,
  receipts: (json['receipts'] as num).toInt(),
  received: json['received'] as bool,
  suggestedIngredientId: (json['suggested_ingredient_id'] as num?)?.toInt(),
  amount: json['amount'] as String?,
  receivedAmount: json['received_amount'] as String?,
  remainingAmount: json['remaining_amount'] as String?,
);

Map<String, dynamic> _$PurchasesToJson(Purchases instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'category': instance.category,
  'note': instance.note,
  'created_at': instance.createdAt,
  'user_name': instance.userName,
  'receipts': instance.receipts,
  'received': instance.received,
  'suggested_ingredient_id': instance.suggestedIngredientId,
  'amount': instance.amount,
  'received_amount': instance.receivedAmount,
  'remaining_amount': instance.remainingAmount,
};
