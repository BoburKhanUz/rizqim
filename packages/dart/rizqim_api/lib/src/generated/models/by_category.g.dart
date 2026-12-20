// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'by_category.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ByCategory _$ByCategoryFromJson(Map<String, dynamic> json) => ByCategory(
  type: json['type'] as String,
  category: json['category'] as String?,
  amount: json['amount'] as String,
);

Map<String, dynamic> _$ByCategoryToJson(ByCategory instance) =>
    <String, dynamic>{
      'type': instance.type,
      'category': instance.category,
      'amount': instance.amount,
    };
