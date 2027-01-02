// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data394.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data394 _$Data394FromJson(Map<String, dynamic> json) => Data394(
  branchId: (json['branch_id'] as num).toInt(),
  from: json['from'] as String,
  to: json['to'] as String,
  entries: (json['entries'] as List<dynamic>)
      .map((e) => Entries5.fromJson(e as Map<String, dynamic>))
      .toList(),
  summary: Summary10.fromJson(json['summary'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data394ToJson(Data394 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'from': instance.from,
  'to': instance.to,
  'entries': instance.entries,
  'summary': instance.summary,
};
