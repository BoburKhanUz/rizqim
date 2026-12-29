// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'tender_changes.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

TenderChanges _$TenderChangesFromJson(Map<String, dynamic> json) =>
    TenderChanges(
      count: (json['count'] as num).toInt(),
      amount: json['amount'] as String,
    );

Map<String, dynamic> _$TenderChangesToJson(TenderChanges instance) =>
    <String, dynamic>{'count': instance.count, 'amount': instance.amount};
