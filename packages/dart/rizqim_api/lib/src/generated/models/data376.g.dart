// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data376.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data376 _$Data376FromJson(Map<String, dynamic> json) => Data376(
  branchId: (json['branch_id'] as num).toInt(),
  from: json['from'] as String,
  to: json['to'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries5.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary10.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data376ToJson(Data376 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'from': instance.from,
  'to': instance.to,
  'entries': instance.entries,
  'summary': instance.summary,
};
