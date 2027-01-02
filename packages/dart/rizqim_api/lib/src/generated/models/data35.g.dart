// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data35.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data35 _$Data35FromJson(Map<String, dynamic> json) => Data35(
  balance: json['balance'] as String,
  held: json['held'] as String,
  limit: json['limit'] as String,
  maxPayout: json['max_payout'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data35ToJson(Data35 instance) => <String, dynamic>{
  'balance': instance.balance,
  'held': instance.held,
  'limit': instance.limit,
  'max_payout': instance.maxPayout,
  'entries': instance.entries,
  'next_cursor': instance.nextCursor,
};
