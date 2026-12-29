// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data16.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data16 _$Data16FromJson(Map<String, dynamic> json) => Data16(
  balance: json['balance'] as String,
  held: json['held'] as String,
  limit: json['limit'] as String,
  maxPayout: json['max_payout'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries.fromJson(e as Map<String, dynamic>))
      .toList(),
  nextCursor: json['next_cursor'] as String?,
);

Map<String, dynamic> _$Data16ToJson(Data16 instance) => <String, dynamic>{
  'balance': instance.balance,
  'held': instance.held,
  'limit': instance.limit,
  'max_payout': instance.maxPayout,
  'entries': instance.entries,
  'next_cursor': instance.nextCursor,
};
