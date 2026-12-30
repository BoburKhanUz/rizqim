// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'earlier.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Earlier _$EarlierFromJson(Map<String, dynamic> json) => Earlier(
  count: (json['count'] as num).toInt(),
  amount: json['amount'] as String,
  items: (json['items'] as List<dynamic>)
      .map((e) => Items20.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$EarlierToJson(Earlier instance) => <String, dynamic>{
  'count': instance.count,
  'amount': instance.amount,
  'items': instance.items,
};
